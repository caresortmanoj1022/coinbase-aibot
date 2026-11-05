import 'package:flutter/material.dart';

import '../demo_controller.dart';
import 'ai_screen.dart';
import 'perp_screen.dart';
import 'study_screen.dart';

/// Research results: BTC Perp (futures) track, AI model results and the options holding-time study.
class ResearchScreen extends StatefulWidget {
  const ResearchScreen({super.key, required this.c});

  final DemoController c;

  @override
  State<ResearchScreen> createState() => _ResearchScreenState();
}

class _ResearchScreenState extends State<ResearchScreen> {
  int _view = 0;

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
        child: SizedBox(
          width: double.infinity,
          child: SegmentedButton<int>(
            segments: const [
              ButtonSegment(value: 0, label: Text('BTC Perp')),
              ButtonSegment(value: 1, label: Text('AI model')),
              ButtonSegment(value: 2, label: Text('Options')),
            ],
            selected: {_view},
            showSelectedIcon: false,
            onSelectionChanged: (v) => setState(() => _view = v.first),
          ),
        ),
      ),
      Expanded(
        child: switch (_view) {
          1 => AiScreen(c: widget.c),
          2 => StudyScreen(c: widget.c),
          _ => PerpScreen(c: widget.c),
        },
      ),
    ]);
  }
}
