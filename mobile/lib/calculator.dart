/// Strategy calculator maths (same as the website): how often must a trade be right just to break even?
library;

class HoldMove {
  const HoldMove({required this.label, required this.minutes, required this.meanAbsMove, this.estimated = false});

  factory HoldMove.fromJson(Map<String, dynamic> j) => HoldMove(
        label: j['label'] as String,
        minutes: (j['minutes'] as num).toDouble(),
        meanAbsMove: (j['mean_abs_move'] as num).toDouble(),
        estimated: j['estimated'] == true,
      );

  final String label;
  final double minutes;

  /// Average size of the BTC move over this holding time, as a fraction (0.0004 = 0.04%).
  final double meanAbsMove;
  final bool estimated;
}

enum Verdict { impossible, notRealistic, hard, needsEdge }

extension VerdictText on Verdict {
  String get text => switch (this) {
        Verdict.impossible => 'Impossible',
        Verdict.notRealistic => 'Not realistic',
        Verdict.hard => 'Hard',
        Verdict.needsEdge => 'Needs a real edge',
      };
}

/// Cost per round trip as a fraction of the position: market orders pay the spread plus the taker fee twice,
/// limit (maker) orders pay only the maker fee twice.
double tradeCost({required bool limit, required double spread, required double takerFee, required double makerFee}) =>
    limit ? 2 * makerFee : spread + 2 * takerFee;

/// Share of trades that must win to break even, if a win earns the average move and a loss loses it, and every
/// trade pays [cost]: (move + cost) / (2 × move).
double breakEvenWinRate(double move, double cost) => move <= 0 ? double.infinity : (move + cost) / (2 * move);

Verdict verdictFor(double be) => be >= 1
    ? Verdict.impossible
    : be >= 0.6
        ? Verdict.notRealistic
        : be >= 0.53
            ? Verdict.hard
            : Verdict.needsEdge;
