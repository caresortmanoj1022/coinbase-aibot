import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'demo_controller.dart';
import 'screens/active_trade_screen.dart';
import 'screens/controls_screen.dart';
import 'screens/dashboard_screen.dart';
import 'screens/history_screen.dart';
import 'screens/login_screen.dart';
import 'screens/performance_screen.dart';
import 'screens/study_screen.dart';
import 'theme.dart';
import 'widgets.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setSystemUIOverlayStyle(const SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.light,
    systemNavigationBarColor: AppColors.surface,
  ));
  runApp(BotApp(controller: DemoController()..load()));
}

class BotApp extends StatelessWidget {
  const BotApp({super.key, required this.controller});

  final DemoController controller;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'BTC Options Bot',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      home: ListenableBuilder(
        listenable: controller,
        builder: (context, _) {
          if (controller.session == null) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          return controller.loggedIn ? HomeShell(c: controller) : LoginScreen(controller: controller);
        },
      ),
    );
  }
}

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.c});

  final DemoController c;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _tab = 0;
  final _replayRequests = ValueNotifier<int>(0);

  static const _titles = ['Dashboard', 'Bot controls', 'Active trade', 'Trade history', 'Performance', 'Holding-time study'];

  @override
  void dispose() {
    _replayRequests.dispose();
    super.dispose();
  }

  void _replay() {
    setState(() => _tab = 2);
    _replayRequests.value++;
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.c;
    return Scaffold(
      appBar: AppBar(
        title: Text(_titles[_tab], style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 22)),
        actions: [
          const Padding(padding: EdgeInsets.only(right: 4), child: Center(child: Tag('PAPER · DEMO'))),
          IconButton(
            tooltip: 'Log out',
            icon: const Icon(Icons.logout_rounded),
            onPressed: c.logout,
          ),
        ],
      ),
      body: IndexedStack(
        index: _tab,
        children: [
          DashboardScreen(c: c),
          ControlsScreen(c: c, onReplay: _replay),
          ActiveTradeScreen(c: c, replayRequests: _replayRequests),
          HistoryScreen(c: c),
          PerformanceScreen(c: c),
          StudyScreen(c: c),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.accent.withValues(alpha: 0.18),
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.space_dashboard_outlined), selectedIcon: Icon(Icons.space_dashboard), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.tune_outlined), selectedIcon: Icon(Icons.tune), label: 'Controls'),
          NavigationDestination(icon: Icon(Icons.timer_outlined), selectedIcon: Icon(Icons.timer), label: 'Active'),
          NavigationDestination(icon: Icon(Icons.receipt_long_outlined), selectedIcon: Icon(Icons.receipt_long), label: 'History'),
          NavigationDestination(icon: Icon(Icons.insights_outlined), selectedIcon: Icon(Icons.insights), label: 'Stats'),
          NavigationDestination(icon: Icon(Icons.science_outlined), selectedIcon: Icon(Icons.science), label: 'Study'),
        ],
      ),
    );
  }
}
