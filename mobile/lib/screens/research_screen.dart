import 'package:flutter/material.dart';

import '../api.dart';
import '../demo_controller.dart';
import '../theme.dart';
import 'ai_screen.dart';
import 'calculator_screen.dart';
import 'perp_screen.dart';
import 'study_screen.dart';

/// Research results: BTC Perp (futures) track, AI model results, the options holding-time study and the
/// strategy calculator.
class ResearchScreen extends StatefulWidget {
  const ResearchScreen({super.key, required this.c, required this.api, required this.owner, required this.active});

  final DemoController c;
  final ApiClient api;
  final bool owner;
  final bool active;

  @override
  State<ResearchScreen> createState() => _ResearchScreenState();
}

class _ResearchScreenState extends State<ResearchScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 4, vsync: this)..addListener(() => setState(() {}));

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      TabBar(
        controller: _tabs,
        isScrollable: true,
        tabAlignment: TabAlignment.start,
        dividerColor: AppColors.border,
        labelStyle: const TextStyle(fontWeight: FontWeight.w700),
        tabs: const [Tab(text: 'BTC Perp'), Tab(text: 'AI model'), Tab(text: 'Options study'), Tab(text: 'Calculator')],
      ),
      Expanded(
        child: TabBarView(controller: _tabs, children: [
          PerpScreen(c: widget.c),
          AiScreen(c: widget.c),
          StudyScreen(c: widget.c),
          CalculatorScreen(api: widget.api, owner: widget.owner, active: widget.active && _tabs.index == 3),
        ]),
      ),
    ]);
  }
}
