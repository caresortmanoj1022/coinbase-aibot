import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

class ControlsScreen extends StatelessWidget {
  const ControlsScreen({super.key, required this.c, required this.onReplay});

  final DemoController c;
  final VoidCallback onReplay;

  void _snack(BuildContext context, String text) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(text), behavior: SnackBarBehavior.floating));
  }

  Future<void> _emergency(BuildContext context) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surface,
        title: const Text('Emergency stop?'),
        content: const Text('Stops the bot immediately and closes any open position at the best available price.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.red),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Emergency stop'),
          ),
        ],
      ),
    );
    if (ok == true) {
      c.stop();
      if (context.mounted) _snack(context, 'Emergency stop executed. No open position. Bot locked until restarted.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = c.session!;
    final now = c.current;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        AppCard(
          child: Row(children: [
            const Text('Current status', style: TextStyle(color: AppColors.muted)),
            const Spacer(),
            StatusPill(c.status),
          ]),
        ),
        const SizedBox(height: 14),
        Row(children: [
          Expanded(
            child: _BigButton(
              label: 'Start bot',
              icon: Icons.play_arrow_rounded,
              color: AppColors.green,
              enabled: !c.running,
              onTap: () {
                c.start();
                _snack(context, 'Bot started. Waiting for a ≥ ${pct(s.threshold, digits: 0)} opportunity.');
              },
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: _BigButton(
              label: 'Stop bot',
              icon: Icons.pause_rounded,
              color: AppColors.muted,
              enabled: c.running,
              onTap: () {
                c.stop();
                _snack(context, 'Bot stopped. No new entries; open positions exit on schedule.');
              },
            ),
          ),
        ]),
        const SizedBox(height: 12),
        _BigButton(
          label: 'Emergency stop',
          icon: Icons.warning_amber_rounded,
          color: AppColors.red,
          enabled: true,
          filled: true,
          onTap: () => _emergency(context),
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(
            minimumSize: const Size.fromHeight(50),
            side: const BorderSide(color: AppColors.border),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
          ),
          onPressed: onReplay,
          icon: const Icon(Icons.replay),
          label: const Text('Replay a recorded test trade'),
        ),
        const SectionTitle('Risk settings'),
        AppCard(
          child: Column(children: [
            _Setting(Icons.psychology_outlined, 'AI confidence threshold', '≥ ${pct(s.threshold, digits: 0)}'),
            _Setting(Icons.pie_chart_outline, 'Capital per trade', '${pct(s.allocationPct, digits: 0)} of balance'),
            _Setting(Icons.shield_outlined, 'Stop loss (per trade)', '${pct(s.stopLossPct, digits: 0)} · ${s.stopReference} price'),
            _Setting(Icons.timer_outlined, 'Max holding period', '${s.maxHoldSeconds.toStringAsFixed(0)} s after fill'),
            const _Setting(Icons.trending_up, 'Compounding', 'On'),
            const _Setting(Icons.layers_outlined, 'Open positions', 'Max 1'),
            _Setting(Icons.bolt_outlined, 'Order latency (simulated)', '${s.latencyMs} ms'),
            _Setting(Icons.memory, 'Model', s.modelVersion, last: true),
          ]),
        ),
        const SizedBox(height: 8),
        const Text('Only the account owner can change risk settings.',
            style: TextStyle(color: AppColors.muted, fontSize: 12)),
        const SectionTitle('Best candidates right now'),
        for (final cand in [now.bestCall, now.bestPut])
          if (cand != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: AppCard(
                child: Column(children: [
                  Row(children: [
                    SidePill(cand.instrument.endsWith('-C') ? 'CALL' : 'PUT'),
                    const SizedBox(width: 10),
                    Expanded(
                        child: Text(cand.instrument,
                            style: const TextStyle(fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis)),
                  ]),
                  const SizedBox(height: 8),
                  KV('Bid / ask', '${cand.bid} / ${cand.ask} BTC'),
                  KV('Spread', pct(cand.spreadPct),
                      color: cand.spreadPct > s.stopLossPct ? AppColors.red : AppColors.text),
                  KV('Model confidence', pct(cand.probability, digits: 2), bold: true),
                ]),
              ),
            ),
      ],
    );
  }
}

class _BigButton extends StatelessWidget {
  const _BigButton({
    required this.label,
    required this.icon,
    required this.color,
    required this.enabled,
    required this.onTap,
    this.filled = false,
  });

  final String label;
  final IconData icon;
  final Color color;
  final bool enabled;
  final bool filled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final bg = filled ? color : color.withValues(alpha: enabled ? 0.14 : 0.05);
    final fg = filled ? Colors.white : (enabled ? color : AppColors.muted.withValues(alpha: 0.5));
    return Material(
      color: bg,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: enabled ? onTap : null,
        child: SizedBox(
          height: 60,
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, color: fg),
            const SizedBox(width: 8),
            Text(label, style: TextStyle(color: fg, fontWeight: FontWeight.w700, fontSize: 15)),
          ]),
        ),
      ),
    );
  }
}

class _Setting extends StatelessWidget {
  const _Setting(this.icon, this.title, this.value, {this.last = false});

  final IconData icon;
  final String title;
  final String value;
  final bool last;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 11),
      decoration: BoxDecoration(
        border: last ? null : const Border(bottom: BorderSide(color: AppColors.border)),
      ),
      child: Row(children: [
        Icon(icon, size: 19, color: AppColors.accent),
        const SizedBox(width: 12),
        Expanded(child: Text(title, style: const TextStyle(fontSize: 14))),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
      ]),
    );
  }
}
