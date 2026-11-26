import 'package:flutter/material.dart';

import '../api.dart';
import '../theme.dart';
import 'autobot_screen.dart';
import 'settings_screen.dart';

/// The automatic bot, live from the server, and its risk settings.
class BotScreen extends StatefulWidget {
  const BotScreen({super.key, required this.api, required this.owner, required this.active});

  final ApiClient api;
  final bool owner;
  final bool active;

  @override
  State<BotScreen> createState() => _BotScreenState();
}

class _BotScreenState extends State<BotScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 2, vsync: this)..addListener(() => setState(() {}));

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
        dividerColor: AppColors.border,
        labelStyle: const TextStyle(fontWeight: FontWeight.w700),
        tabs: const [Tab(text: 'Live'), Tab(text: 'Settings')],
      ),
      Expanded(
        child: TabBarView(controller: _tabs, children: [
          AutoBotScreen(
            api: widget.api,
            owner: widget.owner,
            active: widget.active && _tabs.index == 0,
            onOpenSettings: () => _tabs.animateTo(1),
          ),
          SettingsScreen(api: widget.api, owner: widget.owner, active: widget.active && _tabs.index == 1),
        ]),
      ),
    ]);
  }
}
