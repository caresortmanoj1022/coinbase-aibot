import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../format.dart';
import '../models.dart';
import '../theme.dart';
import '../widgets.dart';

/// Shows the open position. In demo mode there is never a live position, so this screen replays a
/// recorded trade in slow motion using its real timestamps and prices.
class ActiveTradeScreen extends StatefulWidget {
  const ActiveTradeScreen({super.key, required this.c, required this.replayRequests});

  final DemoController c;
  final ValueNotifier<int> replayRequests;

  @override
  State<ActiveTradeScreen> createState() => _ActiveTradeScreenState();
}

class _ActiveTradeScreenState extends State<ActiveTradeScreen> with SingleTickerProviderStateMixin {
  static const _replayWall = Duration(seconds: 6);
  late final AnimationController _anim = AnimationController(vsync: this, duration: _replayWall);
  late Trade _trade = widget.c.tradesNewestFirst.first;
  int _nextIndex = 0;

  @override
  void initState() {
    super.initState();
    widget.replayRequests.addListener(_onReplayRequest);
    _anim.value = 1;
  }

  @override
  void dispose() {
    widget.replayRequests.removeListener(_onReplayRequest);
    _anim.dispose();
    super.dispose();
  }

  void _onReplayRequest() {
    final trades = widget.c.tradesNewestFirst;
    _play(trades[_nextIndex % trades.length]);
    _nextIndex++;
  }

  void _play(Trade t) {
    setState(() => _trade = t);
    _anim.forward(from: 0);
  }

  @override
  Widget build(BuildContext context) {
    final trades = widget.c.tradesNewestFirst;
    return AnimatedBuilder(
      animation: _anim,
      builder: (context, _) {
        final t = _trade;
        final s = widget.c.session!;
        final start = t.signalMs;
        final end = t.exitFillMs ?? start;
        final span = math.max(1, end - start);
        final nowMs = start + (span * _anim.value).round();
        final fill = t.entryFillMs ?? start;
        final filled = nowMs >= fill;
        final exitStarted = t.exitStartMs != null && nowMs >= t.exitStartMs!;
        final closed = nowMs >= end && _anim.value >= 1;
        final heldMs = filled ? math.max(0, math.min(nowMs, end) - fill) : 0;
        final holdLimitMs = (s.maxHoldSeconds * 1000).round();
        final remainingMs = math.max(0, holdLimitMs - heldMs);
        final playing = _anim.isAnimating;
        final slowFactor = (_replayWall.inMilliseconds / span).round();

        String exitStatus;
        if (closed) {
          exitStatus = 'Closed · ${label(t.exitReason)}';
        } else if (exitStarted) {
          exitStatus = 'Closing';
        } else if (filled) {
          exitStatus = 'Holding';
        } else {
          exitStatus = 'Order pending';
        }
        final stopTriggered = exitStarted && t.exitReason == 'stop_loss';

        return ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          children: [
            AppCard(
              child: Row(children: [
                Icon(playing ? Icons.slow_motion_video : Icons.inventory_2_outlined,
                    color: playing ? AppColors.amber : AppColors.muted),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    playing
                        ? 'Replaying recorded trade #${t.id} in slow motion (×$slowFactor)'
                        : 'No open position. The bot is waiting for a ≥ ${pct(s.threshold, digits: 0)} opportunity. '
                            'Showing the last recorded trade.',
                    style: const TextStyle(fontSize: 13, height: 1.35),
                  ),
                ),
              ]),
            ),
            const SizedBox(height: 18),
            Center(
              child: HoldRing(
                fraction: heldMs / holdLimitMs,
                color: stopTriggered ? AppColors.red : AppColors.accent,
                center: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text((remainingMs / 1000).toStringAsFixed(2),
                      style: const TextStyle(fontSize: 38, fontWeight: FontWeight.w800, letterSpacing: -1)),
                  const Text('seconds remaining', style: TextStyle(color: AppColors.muted, fontSize: 12)),
                  const SizedBox(height: 6),
                  Text('held ${duration(heldMs)} of ${s.maxHoldSeconds.toStringAsFixed(0)} s',
                      style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                ]),
              ),
            ),
            const SizedBox(height: 18),
            AppCard(
              child: Column(children: [
                Row(children: [
                  SidePill(t.side),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(t.instrument,
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15), overflow: TextOverflow.ellipsis),
                  ),
                  if (t.isTest) const Tag('TEST'),
                ]),
                const SizedBox(height: 10),
                KV('Entry price', btc(t.entryPriceBtc)),
                KV('Position amount', '${usd(t.entryCostUsd)} · ${t.contracts} contracts'),
                KV('Entry time', timeMs(t.entryFillMs)),
                KV('Stop loss', stopTriggered ? 'Triggered' : 'Armed (${pct(s.stopLossPct, digits: 0)})',
                    color: stopTriggered ? AppColors.red : AppColors.green, bold: true),
                KV('Exit status', exitStatus, bold: true),
                KV(closed ? 'Realised P&L (after fees)' : 'P&L', closed ? usd(t.netPnlUsd, signed: true) : '—',
                    color: closed ? (t.netPnlUsd >= 0 ? AppColors.green : AppColors.red) : null, bold: true),
              ]),
            ),
            const SectionTitle('Timeline'),
            AppCard(
              child: Column(children: [
                _Step(
                  done: true,
                  title: 'Signal',
                  sub: t.isTest
                      ? 'Test trade: forced for demonstration (model ${pct(t.modelProbability, digits: 2)})'
                      : 'Model confidence ${pct(t.modelProbability, digits: 2)}',
                  time: timeMs(t.signalMs),
                ),
                _Step(
                  done: filled,
                  title: 'Entry filled',
                  sub: '${t.contracts} @ ${btc(t.entryPriceBtc)}'
                      '${t.partialFill ? ' · partial (${t.requestedContracts} requested)' : ''}',
                  time: timeMs(t.entryFillMs),
                ),
                _Step(
                  done: exitStarted,
                  title: t.exitReason == 'stop_loss' ? 'Stop loss triggered' : 'Exit started (${label(t.exitReason)})',
                  sub: 'after ${duration((t.exitStartMs ?? fill) - fill)}',
                  time: timeMs(t.exitStartMs),
                  danger: t.exitReason == 'stop_loss',
                ),
                _Step(
                  done: closed,
                  title: 'Position closed',
                  sub: '@ ${btc(t.exitPriceBtc)} · fees ${usd(t.feesUsd)}',
                  time: timeMs(t.exitFillMs),
                  last: true,
                ),
              ]),
            ),
            const SectionTitle('Replay a trade'),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final tr in trades)
                  ChoiceChip(
                    label: Text('#${tr.id} ${tr.side}'),
                    selected: tr.id == t.id,
                    onSelected: (_) => _play(tr),
                  ),
              ],
            ),
            const SizedBox(height: 14),
            const PaperBanner(
              text: 'Recorded paper trades on live market prices. The 3% stop triggered almost immediately because '
                  'the bid/ask spread plus fees exceeded 3% of the option price.',
            ),
          ],
        );
      },
    );
  }
}

class _Step extends StatelessWidget {
  const _Step({
    required this.done,
    required this.title,
    required this.sub,
    required this.time,
    this.last = false,
    this.danger = false,
  });

  final bool done;
  final String title;
  final String sub;
  final String time;
  final bool last;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final c = done ? (danger ? AppColors.red : AppColors.green) : AppColors.border;
    return IntrinsicHeight(
      child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Column(children: [
          AnimatedContainer(
            duration: const Duration(milliseconds: 250),
            width: 14,
            height: 14,
            margin: const EdgeInsets.only(top: 3),
            decoration: BoxDecoration(shape: BoxShape.circle, color: done ? c : Colors.transparent, border: Border.all(color: c, width: 2)),
          ),
          if (!last) Expanded(child: Container(width: 2, color: AppColors.border)),
        ]),
        const SizedBox(width: 12),
        Expanded(
          child: Padding(
            padding: EdgeInsets.only(bottom: last ? 0 : 16),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(
                  child: Text(title,
                      style: TextStyle(fontWeight: FontWeight.w700, color: done ? AppColors.text : AppColors.muted)),
                ),
                Text(time, style: const TextStyle(color: AppColors.muted, fontSize: 11.5)),
              ]),
              const SizedBox(height: 2),
              Text(sub, style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
            ]),
          ),
        ),
      ]),
    );
  }
}
