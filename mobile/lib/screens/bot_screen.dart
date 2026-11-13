import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../theme.dart';
import '../widgets.dart';
import 'active_trade_screen.dart';
import 'controls_screen.dart';
import 'dashboard_screen.dart';
import 'history_screen.dart';
import 'performance_screen.dart';

/// The automatic bot's pages in one tab. For now they show the paper-trading session recorded on
/// 2 Nov 2026 (the same one the test server shows) until the live engine runs on the cloud server.
class BotScreen extends StatefulWidget {
  const BotScreen({super.key, required this.c});

  final DemoController c;

  @override
  State<BotScreen> createState() => _BotScreenState();
}

class _BotScreenState extends State<BotScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 5, vsync: this);
  final _replayRequests = ValueNotifier<int>(0);

  @override
  void dispose() {
    _tabs.dispose();
    _replayRequests.dispose();
    super.dispose();
  }

  void _replay() {
    _tabs.animateTo(2);
    _replayRequests.value++;
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.c;
    if (c.session == null) return const Center(child: CircularProgressIndicator());
    return Column(children: [
      TabBar(
        controller: _tabs,
        isScrollable: true,
        tabAlignment: TabAlignment.start,
        dividerColor: AppColors.border,
        labelStyle: const TextStyle(fontWeight: FontWeight.w700),
        tabs: const [
          Tab(text: 'Overview'),
          Tab(text: 'Controls'),
          Tab(text: 'Active trade'),
          Tab(text: 'History'),
          Tab(text: 'Performance'),
        ],
      ),
      const Padding(
        padding: EdgeInsets.fromLTRB(16, 10, 16, 0),
        child: PaperBanner(
          text: 'Recorded paper session (2 Nov 2026). The live bot shows here once the cloud server runs.',
        ),
      ),
      Expanded(
        child: TabBarView(controller: _tabs, children: [
          DashboardScreen(c: c),
          ControlsScreen(c: c, onReplay: _replay),
          ActiveTradeScreen(c: c, replayRequests: _replayRequests),
          HistoryScreen(c: c),
          PerformanceScreen(c: c),
        ]),
      ),
    ]);
  }
}
