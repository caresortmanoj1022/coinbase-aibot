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

  test('strategy stats exclude test trades', () {
    final strategy = Stats.compute(session.trades.where((t) => !t.isTest).toList(), session.startingBalanceUsd);
    final all = Stats.compute(session.trades, session.startingBalanceUsd);
    expect(strategy.trades, session.trades.where((t) => !t.isTest).length);
    expect(all.trades, session.trades.length);
    expect(all.equityCurve.length, session.trades.length + 1);
    expect(all.net, closeTo(session.trades.fold<double>(0, (s, t) => s + t.netPnlUsd), 1e-6));
  });
}
