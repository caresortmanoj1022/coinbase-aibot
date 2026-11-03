import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show DateFormat, NumberFormat;

import '../demo_controller.dart';
import '../format.dart';
import '../models.dart';
import '../theme.dart';
import '../widgets.dart';

/// Results of the live holding-time study (15 s to 15 min), recorded from the paper engine.
class StudyScreen extends StatelessWidget {
  const StudyScreen({super.key, required this.c});

  final DemoController c;

  @override
  Widget build(BuildContext context) {
    final s = c.study;
    if (s == null) {
      return const Center(child: Text('Study not available', style: TextStyle(color: AppColors.muted)));
    }
    final when = '${DateFormat('d MMM yyyy, HH:mm').format(s.startedAt.toUtc())} to '
        '${DateFormat('HH:mm').format(s.finishedAt.toUtc())} UTC';
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: const LinearGradient(
              colors: [Color(0xFF14244A), Color(0xFF111A2E)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            border: Border.all(color: const Color(0xFF22325A)),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Paper-trading research · $when', style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12)),
            const SizedBox(height: 8),
            Text('None of the ${NumberFormat('#,###').format(s.totalTrades)} simulated trades made money, at any holding time from 15 seconds to 15 minutes.',
                style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, height: 1.25)),
            const SizedBox(height: 8),
            const Text('The cost of buying and selling an option was larger than what BTC moved. Live Deribit prices, simulated fills, no real money.',
                style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5, height: 1.4)),
          ]),
        ),
        const SizedBox(height: 12),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 12,
          crossAxisSpacing: 12,
          childAspectRatio: 1.35,
          children: [
            StatTile(label: 'Simulated trades', icon: Icons.receipt_long_outlined, value: NumberFormat('#,###').format(s.totalTrades), sub: 'CALL + PUT every 30 s'),
            StatTile(label: 'Winning trades', icon: Icons.emoji_events_outlined, value: '${s.totalWins}', valueColor: AppColors.red, sub: 'Target asked: 93–97%'),
            StatTile(label: 'Average per trade', icon: Icons.account_balance_wallet_outlined, value: pct(s.avgResult), valueColor: AppColors.red, sub: 'After spread and fees'),
            StatTile(label: 'AI rated 93%+', icon: Icons.psychology_outlined, value: '${s.aiTrades93}', sub: 'Of these, won: ${s.aiWins93}'),
          ],
        ),
        const SectionTitle('Every trade finished below break-even'),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Each dot is one simulated trade: its net result as a share of the option price paid. Dashed line = break-even.',
                style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
            const SizedBox(height: 12),
            SizedBox(height: 260, width: double.infinity, child: CustomPaint(painter: _StripPainter(s.trades))),
          ]),
        ),
        const SectionTitle('High AI confidence did not mean wins'),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Share of the hour when the AI scored 93% or more. Under each bar: trades rated 93%+ and how many won.',
                style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
            const SizedBox(height: 12),
            SizedBox(height: 230, width: double.infinity, child: CustomPaint(painter: _ConfPainter(s.rows))),
          ]),
        ),
        const SectionTitle('Results by holding time'),
        AppCard(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          child: Column(children: [
            const _Row(cells: ['Holding', 'Win rate', 'Average', '7% stop hit'], header: true),
            for (final r in s.rows)
              _Row(cells: [r.holdingTime, pct(r.winRate), pct(r.avgResult), pct(r.stop7Triggered, digits: 0)]),
          ]),
        ),
        const SectionTitle('How the test worked'),
        const AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Every 30 seconds for 45 minutes, the engine bought the most at-the-money BTC CALL and PUT (about \$990 each) at the live ask, then sold at the live bid after each holding time, paying exchange fees both ways.',
                style: TextStyle(fontSize: 13, height: 1.5)),
            SizedBox(height: 10),
            _Bullet('Fills assumed instant at the displayed price, slightly better than real trading.'),
            _Bullet('Buying and selling costs about 11% at once, so a 3% or 7% stop is reached almost immediately.'),
            _Bullet('The prototype AI became overconfident at 5 and 15 minutes: 93%+ scores on trades that all lost. A calibrated model is part of Milestone 2.'),
            _Bullet('One hour in one market, not a full backtest. Milestone 2 tests 2–3 years of history.'),
          ]),
        ),
        const SizedBox(height: 14),
        const PaperBanner(text: 'Holding times up to 15 minutes do not cover the cost of entering and leaving an options position. Longer holding times, another instrument or limit orders are next to test, before any real money.'),
      ],
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.cells, this.header = false});

  final List<String> cells;
  final bool header;

  @override
  Widget build(BuildContext context) {
    TextStyle style(int i) => TextStyle(
          fontSize: header ? 11.5 : 13.5,
          fontWeight: header || i == 0 ? FontWeight.w700 : FontWeight.w500,
          color: header ? AppColors.muted : (i == 1 || i == 2 ? AppColors.red : AppColors.text),
        );
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: AppColors.border))),
      child: Row(children: [
        for (var i = 0; i < cells.length; i++)
          Expanded(
            flex: i == 0 ? 5 : 4,
            child: Text(cells[i], textAlign: i == 0 ? TextAlign.left : TextAlign.right, style: style(i)),
          ),
      ]),
    );
  }
}

class _Bullet extends StatelessWidget {
  const _Bullet(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Text('•  ', style: TextStyle(color: AppColors.muted)),
        Expanded(child: Text(text, style: const TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.45))),
      ]),
    );
  }
}

void _label(Canvas canvas, String text, Offset at, {double size = 10.5, Color color = AppColors.muted, bool bold = false, TextAlign align = TextAlign.center}) {
  final tp = TextPainter(
    text: TextSpan(text: text, style: TextStyle(fontSize: size, color: color, fontWeight: bold ? FontWeight.w700 : FontWeight.w400)),
    textDirection: TextDirection.ltr,
  )..layout();
  final dx = align == TextAlign.center ? tp.width / 2 : (align == TextAlign.right ? tp.width : 0);
  tp.paint(canvas, Offset(at.dx - dx, at.dy - tp.height / 2));
}

class _StripPainter extends CustomPainter {
  _StripPainter(this.trades);

  final List<StudyTrade> trades;

  @override
  void paint(Canvas canvas, Size size) {
    const lo = -0.24, hi = 0.02, left = 38.0, bottom = 24.0, top = 8.0;
    double y(double v) => top + (hi - v) / (hi - lo) * (size.height - top - bottom);
    final bw = (size.width - left) / Study.order.length;
    for (final t in [0.0, -0.05, -0.10, -0.15, -0.20]) {
      final paint = Paint()
        ..color = t == 0 ? AppColors.muted : AppColors.border
        ..strokeWidth = 1;
      if (t == 0) {
        for (var x = left; x < size.width; x += 9) {
          canvas.drawLine(Offset(x, y(t)), Offset(math.min(x + 4, size.width), y(t)), paint);
        }
      } else {
        canvas.drawLine(Offset(left, y(t)), Offset(size.width, y(t)), paint);
      }
      _label(canvas, pct(t, digits: 0), Offset(left - 6, y(t)), align: TextAlign.right);
    }
    final dot = Paint()..color = AppColors.accent.withValues(alpha: 0.45);
    for (final t in trades) {
      final i = Study.order.indexOf(t.holdingTime);
      if (i < 0) continue;
      final j = ((math.sin(t.id * 12.9898) * 43758.5453) % 1 + 1) % 1;
      canvas.drawCircle(Offset(left + bw * i + bw * (0.15 + 0.7 * j), y(math.max(lo, t.result))), 2.2, dot);
    }
    for (var i = 0; i < Study.order.length; i++) {
      _label(canvas, Study.order[i], Offset(left + bw * (i + 0.5), size.height - 8), size: 11, color: AppColors.text, bold: true);
    }
  }

  @override
  bool shouldRepaint(_StripPainter old) => old.trades != trades;
}

class _ConfPainter extends CustomPainter {
  _ConfPainter(this.rows);

  final List<StudyRow> rows;

  @override
  void paint(Canvas canvas, Size size) {
    const topV = 0.2, left = 34.0, bottom = 44.0, top = 18.0;
    double y(double v) => top + (topV - v) / topV * (size.height - top - bottom);
    final bw = (size.width - left) / rows.length;
    for (final t in [0.0, 0.05, 0.10, 0.15, 0.20]) {
      canvas.drawLine(Offset(left, y(t)), Offset(size.width, y(t)), Paint()..color = AppColors.border);
      _label(canvas, pct(t, digits: 0), Offset(left - 6, y(t)), align: TextAlign.right);
    }
    for (var i = 0; i < rows.length; i++) {
      final r = rows[i];
      final cx = left + bw * (i + 0.5);
      if (r.aiShare93 > 0) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(Rect.fromLTRB(cx - 12, y(r.aiShare93), cx + 12, y(0)), const Radius.circular(4)),
          Paint()..color = AppColors.accent,
        );
      }
      _label(canvas, pct(r.aiShare93), Offset(cx, y(r.aiShare93) - 9), size: 10, color: AppColors.text, bold: true);
      _label(canvas, r.holdingTime, Offset(cx, size.height - 30), size: 11, color: AppColors.text, bold: true);
      _label(canvas, r.aiTrades93 > 0 ? '${r.aiWins93} of ${r.aiTrades93} won' : 'none',
          Offset(cx, size.height - 12), size: 10, color: r.aiTrades93 > 0 ? AppColors.red : AppColors.muted, bold: r.aiTrades93 > 0);
    }
  }

  @override
  bool shouldRepaint(_ConfPainter old) => old.rows != rows;
}
