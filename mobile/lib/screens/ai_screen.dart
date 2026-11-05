import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show NumberFormat;

import '../demo_controller.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

const _lineColors = [Color(0xFF4F8CFF), Color(0xFFA78BFA), Color(0xFFF5A524)];

double _d(dynamic v) => (v as num?)?.toDouble() ?? 0;
String _hold(int m) => m < 60 ? '$m min' : m < 1440 ? '${m ~/ 60} h' : '${m ~/ 1440} day';

/// Results of AI models v1 and v2 (engine/tools/export_ai_summary.py).
class AiScreen extends StatelessWidget {
  const AiScreen({super.key, required this.c});

  final DemoController c;

  @override
  Widget build(BuildContext context) {
    final s = c.aiModels;
    if (s == null) {
      return const Center(child: Text('AI results not available', style: TextStyle(color: AppColors.muted)));
    }
    final data = s['data'] as Map<String, dynamic>;
    final v2 = ((s['v2'] as Map)['horizons'] as List).cast<Map<String, dynamic>>();
    final v1 = ((s['v1'] as Map)['horizons'] as List).cast<Map<String, dynamic>>();
    final minutes = (data['minutes'] as num).toInt();

    List<Map<String, dynamic>> rows(Map<String, dynamic> h) => (h['confidence_vs_reality'] as List).cast<Map<String, dynamic>>();
    final at97 = [for (final h in v2) for (final r in rows(h)) if (_d(r['confidence']) == 0.97) _d(r['direction_accuracy'])];
    final lo97 = at97.isEmpty ? 0.0 : at97.reduce(math.min);
    final hi97 = at97.isEmpty ? 0.0 : at97.reduce(math.max);
    Map<String, dynamic>? best;
    int bestH = 0;
    for (final h in v2) {
      for (final r in rows(h)) {
        if ((r['signals'] as num) >= 1000 && (best == null || _d(r['direction_accuracy']) > _d(best['direction_accuracy']))) {
          best = r;
          bestH = (h['horizon_min'] as num).toInt();
        }
      }
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: const LinearGradient(colors: [Color(0xFF14244A), Color(0xFF111A2E)], begin: Alignment.topLeft, end: Alignment.bottomRight),
            border: Border.all(color: const Color(0xFF22325A)),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Milestone 2 · AI model · ${NumberFormat('#,###').format(minutes)} minutes of BTC prices',
                style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12)),
            const SizedBox(height: 8),
            Text(
              'We trained two AI models on two years of BTC data. Neither found a reliable profit after costs, '
              'and when they said "97% sure", they were right only ${pct(lo97, digits: 0)}–${pct(hi97, digits: 0)} of the time.',
              style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800, height: 1.3),
            ),
            const SizedBox(height: 8),
            const Text('All results are from data the model never saw while learning.',
                style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5)),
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
            StatTile(label: 'Minutes of data', icon: Icons.receipt_long_outlined, value: NumberFormat('#,###').format(minutes), sub: 'Two years of BTC'),
            const StatTile(label: 'Unseen test', icon: Icons.schedule, value: '12 months', sub: '4 quarterly tests'),
            StatTile(label: 'Best real accuracy', icon: Icons.emoji_events_outlined, value: best == null ? '–' : pct(_d(best['direction_accuracy'])),
                sub: best == null ? null : '${_hold(bestH)} holds · coin flip 50%'),
            StatTile(label: 'AI said 97%', icon: Icons.psychology_outlined, value: '${pct(lo97, digits: 0)}–${pct(hi97, digits: 0)}',
                valueColor: AppColors.red, sub: 'actually right'),
          ],
        ),
        const SectionTitle('Confidence vs reality'),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('How sure the AI said it was (across) against how often it was right (up). An honest model would follow the dashed line.',
                style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
            const SizedBox(height: 12),
            SizedBox(height: 240, width: double.infinity, child: CustomPaint(painter: _ConfPainter([for (final h in v2) rows(h)]))),
            const SizedBox(height: 8),
            Wrap(spacing: 14, children: [
              for (var i = 0; i < v2.length; i++)
                Row(mainAxisSize: MainAxisSize.min, children: [
                  Container(width: 10, height: 10, decoration: BoxDecoration(color: _lineColors[i % 3], shape: BoxShape.circle)),
                  const SizedBox(width: 6),
                  Text(_hold((v2[i]['horizon_min'] as num).toInt()), style: const TextStyle(fontSize: 12)),
                ]),
            ]),
          ]),
        ),
        const SectionTitle('Model v2 · up or down'),
        AppCard(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          child: Column(children: [
            const _Row(cells: ['Hold', 'AUC', 'Best setting', 'Buy always'], header: true),
            for (final h in v2)
              _Row(cells: [
                _hold((h['horizon_min'] as num).toInt()),
                _d(h['direction_auc']).toStringAsFixed(3),
                h['best_strategy'] == null ? '–' : pct(_d((h['best_strategy'] as Map)['total_return'])),
                pct(_d((h['always_long'] as Map)['total_return'])),
              ]),
          ]),
        ),
        const SectionTitle('Model v1 · short holds'),
        AppCard(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          child: Column(children: [
            const _Row(cells: ['Hold', 'AUC', '"97%" signals', 'Best setting'], header: true),
            for (final h in v1)
              _Row(cells: [
                _hold((h['horizon_min'] as num).toInt()),
                _d(((h['sides'] as Map)['long'] as Map)['auc']).toStringAsFixed(2),
                '${(((h['sides'] as Map)['long'] as Map)['signals_97'] as num) + (((h['sides'] as Map)['short'] as Map)['signals_97'] as num)}',
                h['best_strategy'] == null ? 'too few' : pct(_d((h['best_strategy'] as Map)['total_return'])),
              ]),
          ]),
        ),
        const SizedBox(height: 8),
        const Text('v1 learned when BTC would move a lot, not which way, so its high scores did not turn into profit.',
            style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
        const SizedBox(height: 14),
        const PaperBanner(
          text: 'Price history alone does not beat trading costs, and high confidence was not trustworthy on new data, so the bot will not trade on it. '
              'Next: order-book data (now recording every second), lower-cost limit orders, and using the AI for risk control.',
        ),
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
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: AppColors.border))),
      child: Row(children: [
        for (var i = 0; i < cells.length; i++)
          Expanded(
            child: Text(
              cells[i],
              textAlign: i == 0 ? TextAlign.left : TextAlign.right,
              style: TextStyle(
                fontSize: header ? 11.5 : 13.5,
                fontWeight: header || i == 0 ? FontWeight.w700 : FontWeight.w500,
                color: header
                    ? AppColors.muted
                    : (cells[i].startsWith('-') ? AppColors.red : AppColors.text),
              ),
            ),
          ),
      ]),
    );
  }
}

void _text(Canvas canvas, String s, Offset at, {Color color = AppColors.muted, double size = 10, TextAlign align = TextAlign.center}) {
  final tp = TextPainter(text: TextSpan(text: s, style: TextStyle(fontSize: size, color: color)), textDirection: TextDirection.ltr)..layout();
  final dx = align == TextAlign.center ? tp.width / 2 : (align == TextAlign.right ? tp.width : 0);
  tp.paint(canvas, Offset(at.dx - dx, at.dy - tp.height / 2));
}

class _ConfPainter extends CustomPainter {
  _ConfPainter(this.lines);

  final List<List<Map<String, dynamic>>> lines;

  @override
  void paint(Canvas canvas, Size size) {
    const left = 34.0, right = 8.0, top = 8.0, bottom = 22.0;
    double x(double c) => left + (c - 0.5) / 0.5 * (size.width - left - right);
    double y(double a) => top + (1 - (a - 0.2) / 0.8) * (size.height - top - bottom);
    final grid = Paint()..color = AppColors.border;
    for (final a in [0.2, 0.4, 0.5, 0.6, 0.8, 1.0]) {
      canvas.drawLine(Offset(left, y(a)), Offset(size.width - right, y(a)), grid);
      _text(canvas, pct(a, digits: 0), Offset(left - 4, y(a)), align: TextAlign.right);
    }
    for (final c in [0.5, 0.6, 0.7, 0.8, 0.9, 1.0]) {
      _text(canvas, pct(c, digits: 0), Offset(x(c), size.height - 8));
    }
    final dash = Paint()
      ..color = AppColors.muted
      ..strokeWidth = 1;
    for (var t = 0.0; t < 1; t += 0.04) {
      final c0 = 0.5 + 0.5 * t, c1 = 0.5 + 0.5 * math.min(1.0, t + 0.02);
      canvas.drawLine(Offset(x(c0), y(c0)), Offset(x(c1), y(c1)), dash);
    }
    for (var i = 0; i < lines.length; i++) {
      final paint = Paint()
        ..color = _lineColors[i % 3]
        ..strokeWidth = 2.4
        ..style = PaintingStyle.stroke;
      final path = Path();
      final pts = [for (final r in lines[i]) Offset(x(_d(r['confidence'])), y(math.max(0.2, _d(r['direction_accuracy']))))];
      for (var k = 0; k < pts.length; k++) {
        if (k == 0) {
          path.moveTo(pts[k].dx, pts[k].dy);
        } else {
          path.lineTo(pts[k].dx, pts[k].dy);
        }
      }
      canvas.drawPath(path, paint);
      for (final p in pts) {
        canvas.drawCircle(p, 3, Paint()..color = _lineColors[i % 3]);
      }
    }
  }

  @override
  bool shouldRepaint(_ConfPainter old) => old.lines != lines;
}
