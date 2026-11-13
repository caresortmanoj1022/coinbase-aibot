import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'demo_controller.dart';
import 'screens/assets_screen.dart';
import 'screens/bot_screen.dart';
import 'screens/login_screen.dart';
import 'screens/research_screen.dart';
import 'screens/trade_screen.dart';
import 'session.dart';
import 'theme.dart';
import 'widgets.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setSystemUIOverlayStyle(const SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.light,
    systemNavigationBarColor: AppColors.surface,
  ));
  runApp(BotApp(session: AppSession()..restore(), demo: DemoController()..load()));
}

class BotApp extends StatelessWidget {
  const BotApp({super.key, required this.session, required this.demo});

  final AppSession session;

  /// Recorded paper session and bundled studies, shown on the Bot and Research tabs.
  final DemoController demo;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'BTC Options Bot',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      home: ListenableBuilder(
        listenable: session,
        builder: (context, _) {
          if (session.restoring) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          return session.signedIn
              ? HomeShell(key: ValueKey(session.user!.id), session: session, demo: demo)
              : LoginScreen(session: session);
        },
      ),
    );
  }
}

class _Tab {
  const _Tab(this.title, this.label, this.icon, this.selectedIcon);

  final String title;
  final String label;
  final IconData icon;
  final IconData selectedIcon;
}

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.session, required this.demo});

  final AppSession session;
  final DemoController demo;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _tab = 0;

  bool get _owner => widget.session.user?.isOwner ?? false;

  List<_Tab> get _tabs => [
        const _Tab('Trade', 'Trade', Icons.swap_vert, Icons.swap_vert_circle),
        const _Tab('Bot', 'Bot', Icons.smart_toy_outlined, Icons.smart_toy),
        if (_owner) const _Tab('Assets', 'Assets', Icons.account_balance_wallet_outlined, Icons.account_balance_wallet),
        const _Tab('Research', 'Research', Icons.science_outlined, Icons.science),
      ];

  Future<void> _logout() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Sign out?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Sign out')),
        ],
      ),
    );
    if (ok == true) await widget.session.logout();
  }

  @override
  Widget build(BuildContext context) {
    final tabs = _tabs;
    final current = tabs[_tab].title;
    final api = widget.session.api;
    return Scaffold(
      appBar: AppBar(
        title: Text(current, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 22)),
        actions: [
          const Padding(padding: EdgeInsets.only(right: 4), child: Center(child: Tag('PAPER'))),
          IconButton(tooltip: 'Sign out', icon: const Icon(Icons.logout_rounded), onPressed: _logout),
        ],
      ),
      body: IndexedStack(
        index: _tab,
        children: [
          for (final t in tabs)
            switch (t.title) {
              'Trade' => TradeScreen(api: api, active: current == 'Trade'),
              'Bot' => ListenableBuilder(
                  listenable: widget.demo,
                  builder: (_, __) => BotScreen(c: widget.demo, api: api, owner: _owner, active: current == 'Bot')),
              'Assets' => AssetsScreen(api: api, active: current == 'Assets'),
              _ => ListenableBuilder(
                  listenable: widget.demo,
                  builder: (_, __) => widget.demo.session == null
                      ? const Center(child: CircularProgressIndicator())
                      : ResearchScreen(c: widget.demo, api: api, owner: _owner, active: current == 'Research')),
            },
        ],
      ),
      bottomNavigationBar: NavigationBar(
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.accent.withValues(alpha: 0.18),
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [
          for (final t in tabs) NavigationDestination(icon: Icon(t.icon), selectedIcon: Icon(t.selectedIcon), label: t.label),
        ],
      ),
    );
  }
}
