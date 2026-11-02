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
