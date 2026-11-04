double? _d(dynamic v) => v == null ? null : (v as num).toDouble();
int? _i(dynamic v) => v == null ? null : (v as num).toInt();

class Candidate {
  Candidate({
    required this.instrument,
    required this.probability,
    required this.bid,
    required this.ask,
    required this.spreadPct,
    required this.delta,
  });

  final String instrument;
  final double probability;
  final double bid;
  final double ask;
  final double spreadPct;
  final double delta;

  static Candidate? fromJson(Map<String, dynamic>? j) {
    if (j == null) return null;
    return Candidate(
      instrument: j['instrument'] as String,
      probability: _d(j['probability']) ?? 0,
      bid: _d(j['bid']) ?? 0,
      ask: _d(j['ask']) ?? 0,
      spreadPct: _d(j['spread_pct']) ?? 0,
      delta: _d(j['delta']) ?? 0,
    );
  }
}

class Sample {
  Sample({
    required this.tMs,
    required this.status,
    required this.indexUsd,
    required this.confidenceCall,
    required this.confidencePut,
    required this.bestCall,
    required this.bestPut,
    required this.balanceUsd,
  });

  final int tMs;
  final String status;
  final double indexUsd;
  final double? confidenceCall;
  final double? confidencePut;
  final Candidate? bestCall;
  final Candidate? bestPut;
  final double balanceUsd;

  factory Sample.fromJson(Map<String, dynamic> j) => Sample(
        tMs: _i(j['t_ms']) ?? 0,
        status: j['status'] as String? ?? 'stopped',
        indexUsd: _d(j['index_usd']) ?? 0,
        confidenceCall: _d(j['confidence_call']),
        confidencePut: _d(j['confidence_put']),
        bestCall: Candidate.fromJson(j['best_call'] as Map<String, dynamic>?),
        bestPut: Candidate.fromJson(j['best_put'] as Map<String, dynamic>?),
        balanceUsd: _d(j['balance_usd']) ?? 0,
      );
}

class Trade {
  Trade(this.raw);

  final Map<String, dynamic> raw;

  int get id => _i(raw['id'])!;
  bool get isTest => _i(raw['is_test']) == 1;
  String get side => raw['side'] as String;
  String get instrument => raw['instrument'] as String;
  double get contracts => _d(raw['contracts']) ?? 0;
  double get requestedContracts => _d(raw['requested_contracts']) ?? 0;
  double get allocationUsd => _d(raw['allocation_usd']) ?? 0;
  double? get modelProbability => _d(raw['model_probability']);
  int get signalMs => _i(raw['signal_ms']) ?? 0;
  int? get entryFillMs => _i(raw['entry_fill_ms']);
  double? get entryPriceBtc => _d(raw['entry_price_btc']);
  double? get entryIndexUsd => _d(raw['entry_index_usd']);
  double get entryCostUsd => _d(raw['entry_cost_usd']) ?? 0;
  double get entryFeeUsd => _d(raw['entry_fee_usd']) ?? 0;
  int? get exitStartMs => _i(raw['exit_start_ms']);
  int? get exitFillMs => _i(raw['exit_fill_ms']);
  double? get exitPriceBtc => _d(raw['exit_price_btc']);
  double? get exitValueUsd => _d(raw['exit_value_usd']);
  double get exitFeeUsd => _d(raw['exit_fee_usd']) ?? 0;
  int? get holdingMs => _i(raw['holding_ms']);
  double? get grossPnlUsd => _d(raw['gross_pnl_usd']);
  double get netPnlUsd => _d(raw['net_pnl_usd']) ?? 0;
  String? get exitReason => raw['exit_reason'] as String?;
  String get status => raw['status'] as String;
  double? get balanceBeforeUsd => _d(raw['balance_before_usd']);
  double? get balanceAfterUsd => _d(raw['balance_after_usd']);

  double get feesUsd => entryFeeUsd + exitFeeUsd;
  bool get partialFill => contracts + 1e-9 < requestedContracts;
  String get pair => 'BTC/USD';
}

class Session {
  Session({
    required this.recordedAt,
    required this.source,
    required this.settings,
    required this.startingBalanceUsd,
    required this.timeline,
    required this.trades,
    required this.signalsEvaluated,
    required this.signalsAccepted,
    required this.maxProbability,
  });

  final String recordedAt;
  final String source;
  final Map<String, dynamic> settings;
  final double startingBalanceUsd;
  final List<Sample> timeline;
  final List<Trade> trades;
  final int signalsEvaluated;
  final int signalsAccepted;
  final double? maxProbability;

  double get threshold => _d(settings['confidence_threshold']) ?? 0.97;
  double get allocationPct => _d(settings['allocation_pct']) ?? 0.10;
  double get stopLossPct => _d(settings['stop_loss_pct']) ?? 0.03;
  double get maxHoldSeconds => _d(settings['max_hold_seconds']) ?? 15;
  String get stopReference => settings['stop_reference'] as String? ?? 'mark';
  int get latencyMs => _i(settings['simulated_latency_ms']) ?? 0;
  String get modelVersion => settings['model_version'] as String? ?? '–';

  factory Session.fromJson(Map<String, dynamic> j) {
    final signals = j['signals'] as Map<String, dynamic>? ?? const {};
    return Session(
      recordedAt: j['recorded_at'] as String? ?? '',
      source: j['source'] as String? ?? '',
      settings: j['settings'] as Map<String, dynamic>? ?? const {},
      startingBalanceUsd: _d(j['starting_balance_usd']) ?? 0,
      timeline: (j['timeline'] as List)
          .map((e) => Sample.fromJson(e as Map<String, dynamic>))
          .where((s) => s.indexUsd > 0)
          .toList(),
      trades: (j['trades'] as List)
          .map((e) => Trade(e as Map<String, dynamic>))
          .toList(),
      signalsEvaluated: _i(signals['evaluated']) ?? 0,
      signalsAccepted: _i(signals['accepted']) ?? 0,
      maxProbability: _d(signals['max_probability']),
    );
  }
}

class StudyRow {
  StudyRow(this.raw);

  final Map<String, dynamic> raw;

  String get holdingTime => raw['holding_time'] as String;
  int get trades => _i(raw['trades']) ?? 0;
  int get wins => _i(raw['wins']) ?? 0;
  double get winRate => _d(raw['win_rate']) ?? 0;
  double get avgResult => _d(raw['avg_result_pct']) ?? 0;
  double get bestResult => _d(raw['best_result_pct']) ?? 0;
  double get worstResult => _d(raw['worst_result_pct']) ?? 0;
  double get winRateStop7 => _d(raw['win_rate_stop7']) ?? 0;
  double get stop7Triggered => _d(raw['stop7_triggered_share']) ?? 0;
  double get aiShare93 => _d(raw['ai_share_ge_93']) ?? 0;
  int get aiTrades93 => _i(raw['ai_ge_93_trades']) ?? 0;
  int get aiWins93 => _i(raw['ai_ge_93_wins']) ?? 0;
}

class StudyTrade {
  StudyTrade(this.id, this.holdingTime, this.result);

  final int id;
  final String holdingTime;
  final double result;
}

/// Results of the live holding-time study recorded from the paper engine.
class Study {
  Study({required this.startedAt, required this.finishedAt, required this.rows, required this.trades});

  static const order = ['15 s', '30 s', '60 s', '120 s', '5 min', '15 min'];

  final DateTime startedAt;
  final DateTime finishedAt;
  final List<StudyRow> rows;
  final List<StudyTrade> trades;

  int get totalTrades => rows.fold(0, (s, r) => s + r.trades);
  int get totalWins => rows.fold(0, (s, r) => s + r.wins);
  int get aiTrades93 => rows.fold(0, (s, r) => s + r.aiTrades93);
  int get aiWins93 => rows.fold(0, (s, r) => s + r.aiWins93);
  double get avgResult =>
      totalTrades == 0 ? 0 : rows.fold(0.0, (s, r) => s + r.avgResult * r.trades) / totalTrades;

  factory Study.fromJson(Map<String, dynamic> j) {
    final rows = (j['results'] as List).map((e) => StudyRow(e as Map<String, dynamic>)).toList()
      ..sort((a, b) => order.indexOf(a.holdingTime).compareTo(order.indexOf(b.holdingTime)));
    // trades are compact rows: [id, holding_time, side, result_pct]
    final trades = (j['trades'] as List).map((e) {
      final t = e as List;
      return StudyTrade(_i(t[0])!, t[1] as String, _d(t[3])!);
    }).toList();
    return Study(
      startedAt: DateTime.parse(j['started_at'] as String),
      finishedAt: DateTime.parse(j['finished_at'] as String),
      rows: rows,
      trades: trades,
    );
  }
}

class PerpStudyRow {
  PerpStudyRow(this.raw);

  final Map<String, dynamic> raw;

  int get horizonS => _i(raw['horizon_s']) ?? 0;
  int get trades => _i(raw['trades']) ?? 0;
  double get winRate => _d(raw['win_rate']) ?? 0;
  double get winRateBeforeFees => _d(raw['win_rate_before_fees']) ?? 0;
  double get avgResult => _d(raw['avg_result_pct']) ?? 0;
  double get avgMove => _d(raw['avg_abs_move_pct']) ?? 0;

  String get label => horizonS < 60 ? '$horizonS s' : '${horizonS ~/ 60} min';
}

/// Results of the live BTC Perp holding-time study (engine/tools/perp_study.py).
class PerpStudy {
  PerpStudy({required this.startedAt, required this.feePerSide, required this.roundTripCost, required this.rows});

  final DateTime startedAt;
  final double feePerSide;
  final double roundTripCost;
  final List<PerpStudyRow> rows;

  int get totalTrades => rows.fold(0, (s, r) => s + r.trades);

  factory PerpStudy.fromJson(Map<String, dynamic> j) => PerpStudy(
        startedAt: DateTime.parse(j['started_at'] as String),
        feePerSide: _d(j['fee_per_side']) ?? 0,
        roundTripCost: _d(j['round_trip_cost_pct']) ?? 0,
        rows: (j['results'] as List).map((e) => PerpStudyRow(e as Map<String, dynamic>)).toList(),
      );
}

/// Live BTC Perp snapshot from Coinbase public market data.
class PerpSnapshot {
  PerpSnapshot({
    required this.name,
    required this.price,
    required this.bid,
    required this.ask,
    required this.contractSize,
    required this.fundingRate,
    required this.openInterest,
    required this.fetchedAt,
  });

  static const feePerSide = 0.0005; // Coinbase futures guide, to be confirmed with the client's account

  final String name;
  final double price;
  final double bid;
  final double ask;
  final double contractSize;
  final double? fundingRate;
  final double? openInterest;
  final DateTime fetchedAt;

  double get mid => (bid + ask) / 2;
  double get spread => mid > 0 ? (ask - bid) / mid : 0;
  double get roundTripCost => spread + 2 * feePerSide;
  double get contractValue => contractSize * mid;
  double get balanceFor10Pct => contractValue / 0.10;
}

class Stats {
  Stats._({
    required this.trades,
    required this.wins,
    required this.losses,
    required this.invested,
    required this.profit,
    required this.lossTotal,
    required this.net,
    required this.fees,
    required this.calls,
    required this.puts,
    required this.avgHoldingMs,
    required this.maxDrawdown,
    required this.equityCurve,
    required this.growth,
  });

  final int trades;
  final int wins;
  final int losses;
  final double invested;
  final double profit;
  final double lossTotal;
  final double net;
  final double fees;
  final int calls;
  final int puts;
  final double? avgHoldingMs;
  final double maxDrawdown;
  final List<double> equityCurve;
  final double growth;

  double? get winRate => trades == 0 ? null : wins / trades;

  factory Stats.compute(List<Trade> all, double start) {
    final list = [...all]..sort((a, b) => (a.exitFillMs ?? 0).compareTo(b.exitFillMs ?? 0));
    var equity = start;
    var peak = start;
    var dd = 0.0;
    final curve = <double>[start];
    for (final t in list) {
      equity += t.netPnlUsd;
      curve.add(equity);
      if (equity > peak) peak = equity;
      if (peak > 0 && (peak - equity) / peak > dd) dd = (peak - equity) / peak;
    }
    final winners = list.where((t) => t.netPnlUsd > 0);
    final losers = list.where((t) => t.netPnlUsd <= 0);
    final holds = list.map((t) => t.holdingMs).whereType<int>().toList();
    return Stats._(
      trades: list.length,
      wins: winners.length,
      losses: losers.length,
      invested: list.fold(0.0, (s, t) => s + t.entryCostUsd),
      profit: winners.fold(0.0, (s, t) => s + t.netPnlUsd),
      lossTotal: losers.fold(0.0, (s, t) => s + t.netPnlUsd),
      net: list.fold(0.0, (s, t) => s + t.netPnlUsd),
      fees: list.fold(0.0, (s, t) => s + t.feesUsd),
      calls: list.where((t) => t.side == 'CALL').length,
      puts: list.where((t) => t.side == 'PUT').length,
      avgHoldingMs: holds.isEmpty ? null : holds.reduce((a, b) => a + b) / holds.length,
      maxDrawdown: dd,
      equityCurve: curve,
      growth: start > 0 ? (equity - start) / start : 0,
    );
  }
}
