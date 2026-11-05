import 'dart:convert';
import 'dart:io';

import 'package:btc_options_bot/models.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  final session = Session.fromJson(
      jsonDecode(File('assets/demo_session.json').readAsStringSync()) as Map<String, dynamic>);

  test('recorded session loads', () {
    expect(session.timeline, isNotEmpty);
    expect(session.trades, isNotEmpty);
    expect(session.threshold, 0.97);
  });

  test('holding-time study loads in display order', () {
    final study = Study.fromJson(
        jsonDecode(File('assets/holding_time_study.json').readAsStringSync()) as Map<String, dynamic>);
    expect(study.rows.map((r) => r.holdingTime).toList(), Study.order);
    expect(study.trades.length, study.totalTrades);
    expect(study.totalWins, 0);
  });

  test('BTC Perp study loads with a positive round-trip cost', () {
    final perp = PerpStudy.fromJson(
        jsonDecode(File('assets/perp_study.json').readAsStringSync()) as Map<String, dynamic>);
    expect(perp.rows.length, 6);
    expect(perp.rows.first.label, '15 s');
    expect(perp.rows.last.label, '15 min');
    expect(perp.roundTripCost, greaterThan(0));
  });

  test('AI model summary has both models and the confidence curve', () {
    final s = jsonDecode(File('assets/ai_models.json').readAsStringSync()) as Map<String, dynamic>;
    final v2 = ((s['v2'] as Map)['horizons'] as List);
    expect(v2.length, 3);
    expect((((s['v1'] as Map)['horizons']) as List).length, 3);
    expect(((v2.first as Map)['confidence_vs_reality'] as List), isNotEmpty);
  });

  test('perp snapshot cost maths', () {
    final s = PerpSnapshot(name: 'BTC PERP', price: 78585, bid: 78580, ask: 78590, contractSize: 0.01,
        fundingRate: null, openInterest: null, fetchedAt: DateTime(2026));
    expect(s.spread, closeTo(10 / 78585, 1e-12));
    expect(s.roundTripCost, closeTo(10 / 78585 + 0.001, 1e-12));
    expect(s.balanceFor10Pct, closeTo(7858.5, 1e-6));
  });

  test('strategy stats exclude test trades', () {
    final strategy = Stats.compute(session.trades.where((t) => !t.isTest).toList(), session.startingBalanceUsd);
    final all = Stats.compute(session.trades, session.startingBalanceUsd);
    expect(strategy.trades, session.trades.where((t) => !t.isTest).length);
    expect(all.trades, session.trades.length);
    expect(all.equityCurve.length, session.trades.length + 1);
    expect(all.net, closeTo(session.trades.fold<double>(0, (s, t) => s + t.netPnlUsd), 1e-6));
  });
}
