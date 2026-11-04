import 'package:flutter/material.dart';

import '../demo_controller.dart';
import 'perp_screen.dart';
import 'study_screen.dart';

/// Research results: the options holding-time study and the BTC Perp (futures) track.
class ResearchScreen extends StatefulWidget {
  const ResearchScreen({super.key, required this.c});

  final DemoController c;

  @override
  State<ResearchScreen> createState() => _ResearchScreenState();
}

class _ResearchScreenState extends State<ResearchScreen> {
  bool _perp = true;

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
        child: SizedBox(
          width: double.infinity,
          child: SegmentedButton<bool>(
            segments: const [
              ButtonSegment(value: true, label: Text('BTC Perp')),
              ButtonSegment(value: false, label: Text('Options study')),
            ],
            selected: {_perp},
            showSelectedIcon: false,
            onSelectionChanged: (v) => setState(() => _perp = v.first),
          ),
        ),
      ),
      Expanded(child: _perp ? PerpScreen(c: widget.c) : StudyScreen(c: widget.c)),
    ]);
  }
}
