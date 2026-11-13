/// Data for the Trade screen (manual CALL / PUT practice trades, settled by the server on live Coinbase prices).
library;

double _d(dynamic v) => v == null ? 0 : (v as num).toDouble();
double? _dn(dynamic v) => v == null ? null : (v as num).toDouble();

class PracticeTrade {
  const PracticeTrade({
    required this.id,
    required this.side,
    required this.status,
    required this.amountUsd,
    required this.holdSeconds,
    required this.entryPrice,
    required this.entryAtMs,
    required this.exitDueMs,
    required this.feePerSide,
    this.exitPrice,
    this.grossPnlUsd,
    this.feesUsd,
    this.netPnlUsd,
    this.balanceAfterUsd,
    this.settledLateSeconds,
  });

  factory PracticeTrade.fromJson(Map<String, dynamic> j) => PracticeTrade(
        id: (j['id'] as num).toInt(),
        side: j['side'] as String,
        status: j['status'] as String? ?? 'open',
        amountUsd: _d(j['amount_usd']),
        holdSeconds: (j['hold_seconds'] as num).toInt(),
        entryPrice: _d(j['entry_price']),
        entryAtMs: (j['entry_at_ms'] as num).toInt(),
        exitDueMs: (j['exit_due_ms'] as num).toInt(),
        feePerSide: _d(j['fee_per_side']),
        exitPrice: _dn(j['exit_price']),
        grossPnlUsd: _dn(j['gross_pnl_usd']),
        feesUsd: _dn(j['fees_usd']),
        netPnlUsd: _dn(j['net_pnl_usd']),
        balanceAfterUsd: _dn(j['balance_after_usd']),
        settledLateSeconds: (j['settled_late_seconds'] as num?)?.toInt(),
      );

  final int id;
  final String side;
  final String status;
  final double amountUsd;
  final int holdSeconds;
  final double entryPrice;
  final int entryAtMs;
  final int exitDueMs;
  final double feePerSide;
  final double? exitPrice;
  final double? grossPnlUsd;
  final double? feesUsd;
  final double? netPnlUsd;
  final double? balanceAfterUsd;
  final int? settledLateSeconds;

  bool get open => status == 'open';

  /// Result if the trade closed at this bid / ask, with the same maths the server uses to settle it:
  /// CALL sells at the bid, PUT buys back at the ask, and the fee is paid on both sides.
  double? estimate(double? bid, double? ask) {
    if (bid == null || ask == null || bid <= 0 || ask <= 0 || entryPrice <= 0) return null;
    final exit = side == 'CALL' ? bid : ask;
    final btc = amountUsd / entryPrice;
    final gross = side == 'CALL' ? btc * (exit - entryPrice) : btc * (entryPrice - exit);
    return gross - feePerSide * (amountUsd + btc * exit);
  }
}

class PracticeStats {
  const PracticeStats({required this.trades, required this.wins, required this.losses, this.winRate, required this.netPnlUsd, required this.feesUsd});

  factory PracticeStats.fromJson(Map<String, dynamic> j) => PracticeStats(
        trades: (j['trades'] as num).toInt(),
        wins: (j['wins'] as num).toInt(),
        losses: (j['losses'] as num).toInt(),
        winRate: _dn(j['win_rate']),
        netPnlUsd: _d(j['net_pnl_usd']),
        feesUsd: _d(j['fees_usd']),
      );

  final int trades;
  final int wins;
  final int losses;
  final double? winRate;
  final double netPnlUsd;
  final double feesUsd;
}

class PracticeState {
  const PracticeState({
    required this.balanceUsd,
    required this.holds,
    required this.stats,
    required this.recent,
    required this.serverTimeMs,
    this.open,
  });

  factory PracticeState.fromJson(Map<String, dynamic> j) => PracticeState(
        balanceUsd: _d(j['balance_usd']),
        holds: (j['holds'] as List).map((e) => (e as num).toInt()).toList(),
        stats: PracticeStats.fromJson(j['stats'] as Map<String, dynamic>),
        recent: (j['recent'] as List).map((e) => PracticeTrade.fromJson(e as Map<String, dynamic>)).toList(),
        serverTimeMs: (j['server_time_ms'] as num).toInt(),
        open: j['open'] == null ? null : PracticeTrade.fromJson(j['open'] as Map<String, dynamic>),
      );

  final double balanceUsd;
  final List<int> holds;
  final PracticeStats stats;
  final List<PracticeTrade> recent;
  final int serverTimeMs;
  final PracticeTrade? open;
}

/// Live BTC Perp quote from the server (Coinbase public prices plus the account's real fee).
class MarketQuote {
  const MarketQuote({required this.price, this.bid, this.ask, this.roundTripCostPct, required this.feePerSide, this.feeSource});

  factory MarketQuote.fromJson(Map<String, dynamic> j) => MarketQuote(
        price: _d(j['price']),
        bid: _dn(j['bid']),
        ask: _dn(j['ask']),
        roundTripCostPct: _dn(j['round_trip_cost_pct']),
        feePerSide: _d(j['fee_per_side']),
        feeSource: j['fee_source'] as String?,
      );

  final double price;
  final double? bid;
  final double? ask;
  final double? roundTripCostPct;
  final double feePerSide;
  final String? feeSource;
}

String holdText(int s) => s < 60 ? '$s sec' : '${s ~/ 60} min';
