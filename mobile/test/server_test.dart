import 'dart:convert';

import 'package:btc_options_bot/api.dart';
import 'package:btc_options_bot/calculator.dart';
import 'package:btc_options_bot/practice.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  group('ApiClient', () {
    test('sends the token and decodes JSON', () async {
      late http.Request seen;
      final api = ApiClient(
        baseUrl: 'https://example.test/app/',
        client: MockClient((req) async {
          seen = req;
          return http.Response(jsonEncode({'ok': true}), 200);
        }),
      )..token = 'abc';
      final r = await api.post('/practice/trades', {'side': 'CALL'});
      expect(r['ok'], true);
      expect(seen.url.toString(), 'https://example.test/app/api/v1/practice/trades');
      expect(seen.headers['Authorization'], 'Bearer abc');
      expect(jsonDecode(seen.body), {'side': 'CALL'});
    });

    test('shows the first validation error', () async {
      final api = ApiClient(
        baseUrl: 'https://example.test',
        client: MockClient((_) async => http.Response(
            jsonEncode({'message': 'The given data was invalid.', 'errors': {'amount_usd': ['The amount cannot be more than your practice balance.']}}),
            422)),
      );
      expect(
        () => api.post('/practice/trades', {}),
        throwsA(isA<ApiException>()
            .having((e) => e.message, 'message', 'The amount cannot be more than your practice balance.')
            .having((e) => e.status, 'status', 422)),
      );
    });

    test('an expired login signs the user out', () async {
      var expired = false;
      final api = ApiClient(
        baseUrl: 'https://example.test',
        client: MockClient((_) async => http.Response(jsonEncode({'message': 'Unauthenticated.'}), 401)),
      )
        ..token = 'old'
        ..onUnauthorised = () => expired = true;
      await expectLater(api.get('/practice'), throwsA(isA<ApiException>().having((e) => e.unauthorised, 'unauthorised', true)));
      expect(expired, true);
    });

    test('two-step login: the server asking for the code is recognised', () async {
      final api = ApiClient(
        baseUrl: 'https://example.test',
        client: MockClient((_) async => http.Response(
            jsonEncode({'message': 'Enter the 6-digit code from your authenticator app.', 'two_factor_required': true,
                'errors': {'code': ['Enter the 6-digit code from your authenticator app.']}}),
            422)),
      );
      await expectLater(
        api.post('/auth/login', {}),
        throwsA(isA<ApiException>()
            .having((e) => e.needsCode, 'needsCode', true)
            .having((e) => e.message, 'message', contains('6-digit code'))),
      );
      final wrongPassword = ApiClient(
        baseUrl: 'https://example.test',
        client: MockClient((_) async => http.Response(jsonEncode({'errors': {'password': ['Your app password is not correct.']}}), 422)),
      );
      await expectLater(wrongPassword.put('/settings', {}), throwsA(isA<ApiException>().having((e) => e.needsCode, 'needsCode', false)));
    });

    test('a non-JSON hosting error still gives a readable message', () async {
      final api = ApiClient(baseUrl: 'https://example.test', client: MockClient((_) async => http.Response('<html>', 503)));
      await expectLater(api.get('/practice'), throwsA(isA<ApiException>().having((e) => e.message, 'message', contains('503'))));
    });
  });

  group('practice trade estimate (same maths as the server)', () {
    PracticeTrade trade(String side) => PracticeTrade.fromJson({
          'id': 1, 'side': side, 'status': 'open', 'amount_usd': 1000, 'hold_seconds': 15,
          'entry_price': 100000, 'entry_at_ms': 0, 'exit_due_ms': 15000, 'fee_per_side': 0.001,
        });

    test('CALL sells at the bid and pays the fee both ways', () {
      // 0.01 BTC, sold at 100,100: +1.00 gross; fees 0.001 × (1000 + 1001) = 2.001
      expect(trade('CALL').estimate(100100, 100110), closeTo(1.0 - 2.001, 1e-9));
    });

    test('PUT buys back at the ask', () {
      // 0.01 BTC, bought back at 99,950: +0.50 gross; fees 0.001 × (1000 + 999.5) = 1.9995
      expect(trade('PUT').estimate(99940, 99950), closeTo(0.5 - 1.9995, 1e-9));
    });

    test('no estimate without prices', () {
      expect(trade('CALL').estimate(null, 1), isNull);
    });
  });

  test('practice state parses the server response', () {
    final p = PracticeState.fromJson({
      'starting_balance_usd': 10000, 'balance_usd': 9998.5, 'holds': [15, 30, 60, 120, 300], 'open': null,
      'stats': {'trades': 1, 'wins': 0, 'losses': 1, 'win_rate': 0, 'net_pnl_usd': -1.5, 'fees_usd': 1.6},
      'recent': [
        {'id': 3, 'side': 'PUT', 'status': 'closed', 'amount_usd': 1000, 'hold_seconds': 15, 'entry_price': 78000.5,
          'entry_at_ms': 1, 'exit_due_ms': 15001, 'exit_price': 78010, 'exit_at_ms': 15100, 'settled_late_seconds': 0,
          'fee_per_side': 0.001, 'gross_pnl_usd': 0.1, 'fees_usd': 1.6, 'net_pnl_usd': -1.5, 'balance_before_usd': 10000,
          'balance_after_usd': 9998.5},
      ],
      'server_time_ms': 123,
    });
    expect(p.open, isNull);
    expect(p.recent.single.netPnlUsd, -1.5);
    expect(p.stats.winRate, 0);
    expect(holdText(15), '15 sec');
    expect(holdText(120), '2 min');
  });

  group('strategy calculator (same maths as the website)', () {
    test('market orders pay spread plus taker fee both ways; limit orders pay maker fee both ways', () {
      expect(tradeCost(limit: false, spread: 0.0001, takerFee: 0.001, makerFee: 0.0004), closeTo(0.0021, 1e-12));
      expect(tradeCost(limit: true, spread: 0.0001, takerFee: 0.001, makerFee: 0.0004), closeTo(0.0008, 1e-12));
    });

    test('break-even win rate and verdicts', () {
      // 15 s: move 0.02%, cost 0.21% -> must win (0.0002 + 0.0021) / 0.0004 = 575% -> impossible
      expect(verdictFor(breakEvenWinRate(0.0002, 0.0021)), Verdict.impossible);
      // 1 day: move 1.6%, cost 0.21% -> 56.6% -> hard
      final be = breakEvenWinRate(0.016, 0.0021);
      expect(be, closeTo(0.565625, 1e-9));
      expect(verdictFor(be), Verdict.hard);
      expect(verdictFor(0.52), Verdict.needsEdge);
      expect(verdictFor(0.7), Verdict.notRealistic);
    });
  });
}
