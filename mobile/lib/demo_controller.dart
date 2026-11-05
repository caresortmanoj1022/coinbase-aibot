import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

import 'models.dart';

/// Offline demo mode: replays a session recorded from the paper engine on live market prices.
/// Bot controls change local state only; no server or exchange is contacted.
class DemoController extends ChangeNotifier {
  Session? session;
  Study? study;
  PerpStudy? perpStudy;
  Map<String, dynamic>? aiModels;
  int _cursor = 0;
  bool running = true;
  bool loggedIn = false;
  Timer? _timer;

  Future<void> load() async {
    final raw = await rootBundle.loadString('assets/demo_session.json');
    session = Session.fromJson(jsonDecode(raw) as Map<String, dynamic>);
    final studyRaw = await rootBundle.loadString('assets/holding_time_study.json');
    study = Study.fromJson(jsonDecode(studyRaw) as Map<String, dynamic>);
    final perpRaw = await rootBundle.loadString('assets/perp_study.json');
    perpStudy = PerpStudy.fromJson(jsonDecode(perpRaw) as Map<String, dynamic>);
    aiModels = jsonDecode(await rootBundle.loadString('assets/ai_models.json')) as Map<String, dynamic>;
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      final s = session;
      if (s == null || s.timeline.isEmpty) return;
      _cursor = (_cursor + 1) % s.timeline.length;
      notifyListeners();
    });
    notifyListeners();
  }

  Sample get current => session!.timeline[_cursor];

  /// The most recent [n] samples ending at the replay cursor.
  List<Sample> recent(int n) {
    final t = session!.timeline;
    final end = _cursor + 1;
    final start = end - n < 0 ? 0 : end - n;
    return t.sublist(start, end);
  }

  String get status {
    if (!running) return 'stopped';
    final s = current.status;
    return s == 'stopped' ? 'waiting_for_opportunity' : s;
  }

  double get balanceUsd {
    final trades = session!.trades;
    return trades.isEmpty ? session!.startingBalanceUsd : trades.last.balanceAfterUsd ?? session!.startingBalanceUsd;
  }

  double get nextAllocationUsd => balanceUsd * session!.allocationPct;

  List<Trade> get tradesNewestFirst => session!.trades.reversed.toList();

  Stats stats({required bool includeTest}) => Stats.compute(
        session!.trades.where((t) => includeTest || !t.isTest).toList(),
        session!.startingBalanceUsd,
      );

  void login() {
    loggedIn = true;
    notifyListeners();
  }

  void logout() {
    loggedIn = false;
    notifyListeners();
  }

  void start() {
    running = true;
    notifyListeners();
  }

  void stop() {
    running = false;
    notifyListeners();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
