import 'package:flutter/material.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

/// The owner's own Coinbase account, read-only: balances, fee level, and connecting / disconnecting a View-only key.
/// The key is sent once to the server, checked with Coinbase and stored there encrypted; it is never kept on the phone.
class AssetsScreen extends StatefulWidget {
  const AssetsScreen({super.key, required this.api, required this.active});

  final ApiClient api;
  final bool active;

  @override
  State<AssetsScreen> createState() => _AssetsScreenState();
}

class _AssetsScreenState extends State<AssetsScreen> {
  Map<String, dynamic>? _wallet;
  Map<String, dynamic>? _conn;
  String? _err;
  bool _loading = false;

  ApiClient get api => widget.api;

  @override
  void initState() {
    super.initState();
    if (widget.active) _load();
  }

  @override
  void didUpdateWidget(AssetsScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _load();
  }

  Future<void> _load() async {
    if (_loading) return;
    setState(() => _loading = true);
    try {
      final conn = await api.get('/coinbase/connection');
      Map<String, dynamic>? wallet;
      String? walletErr;
      try {
        wallet = await api.get('/wallet');
      } on ApiException catch (e) {
        walletErr = e.message;
      }
      if (!mounted) return;
      setState(() {
        _conn = conn;
        _wallet = wallet;
        _err = walletErr;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _disconnect() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Disconnect Coinbase?'),
        content: const Text('The key is deleted from the server. To remove it completely, also delete it in Coinbase '
            '(Developer Platform → API keys).'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.red),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Disconnect'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await api.delete('/coinbase/connection');
      await _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _connect() async {
    final connected = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (_) => _ConnectSheet(api: api),
    );
    if (connected == true) await _load();
  }

  @override
  Widget build(BuildContext context) {
    final conn = _conn;
    if (conn == null) {
      return Center(
        child: _err == null
            ? const CircularProgressIndicator()
            : Padding(
                padding: const EdgeInsets.all(24),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(_err!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)),
                  const SizedBox(height: 14),
                  OutlinedButton(onPressed: _load, child: const Text('Try again')),
                ]),
              ),
      );
    }
    final connected = conn['connected'] == true;
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          if (connected) ..._connectedView(conn) else _notConnected(),
          SectionTitle('Practice money'),
          _paperCard(),
        ],
      ),
    );
  }

  Widget _notConnected() {
    return AppCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Row(children: [
          Icon(Icons.link_off, color: AppColors.muted),
          SizedBox(width: 8),
          Text('Coinbase not connected', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
        ]),
        const SizedBox(height: 10),
        const Text(
          'Connect your Coinbase account with a View-only API key to see your balances and your real trading fee. '
          'A View-only key cannot trade or move money.',
          style: TextStyle(color: AppColors.muted, height: 1.4),
        ),
        const SizedBox(height: 16),
        SizedBox(
          width: double.infinity,
          height: 50,
          child: FilledButton.icon(
            onPressed: _connect,
            icon: const Icon(Icons.link),
            label: const Text('Connect Coinbase', style: TextStyle(fontWeight: FontWeight.w700)),
          ),
        ),
      ]),
    );
  }

  List<Widget> _connectedView(Map<String, dynamic> conn) {
    final w = _wallet;
    final fee = (conn['fee_tier'] as Map?) ?? const {};
    double? rate(String k) => double.tryParse('${fee[k] ?? ''}');
    final accounts = ((w?['accounts'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final total = (w?['usd_estimate_total'] as num?)?.toDouble();
    return [
      Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(20),
          gradient: const LinearGradient(colors: [Color(0xFF1B2B55), Color(0xFF131824)]),
          border: Border.all(color: AppColors.border),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Estimated total value', style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 13)),
          const SizedBox(height: 4),
          Text(total == null ? '–' : usd(total),
              style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
          const SizedBox(height: 10),
          const Tag('CONNECTED · VIEW ONLY', color: AppColors.green),
          const SizedBox(height: 8),
          Text('Key ${conn['key'] ?? ''}', style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12)),
          if (_err != null) ...[
            const SizedBox(height: 8),
            Text(_err!, style: const TextStyle(color: AppColors.amber, fontSize: 12.5)),
          ],
        ]),
      ),
      SectionTitle('Your Coinbase futures fees'),
      AppCard(
        child: Column(children: [
          KV('Taker fee (market orders)', rate('taker_fee_rate') == null ? '–' : pct(rate('taker_fee_rate'), digits: 3), bold: true),
          KV('Maker fee (limit orders)', rate('maker_fee_rate') == null ? '–' : pct(rate('maker_fee_rate'), digits: 3), bold: true),
          if (fee['pricing_tier'] != null) KV('Fee level', '${fee['pricing_tier']}'),
          const SizedBox(height: 4),
          const Text(
            'Paid on both the buy and the sell. The Trade screen and the studies use these real fees.',
            style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
          ),
        ]),
      ),
      SectionTitle('Your assets', trailing: const Text('from Coinbase', style: TextStyle(color: AppColors.muted, fontSize: 12))),
      AppCard(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
        child: accounts.isEmpty
            ? const Padding(
                padding: EdgeInsets.symmetric(vertical: 14),
                child: Text('No assets found in this Coinbase account.', style: TextStyle(color: AppColors.muted)),
              )
            : Column(children: [
                for (final (i, a) in accounts.indexed) ...[
                  if (i > 0) const Divider(height: 1, color: AppColors.border),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    child: Row(children: [
                      CircleAvatar(
                        radius: 17,
                        backgroundColor: AppColors.surface2,
                        child: Text('${a['code']}'.characters.take(4).toString(),
                            style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w800)),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('${a['name']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                          Text('${a['balance']} ${a['code']}', style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                        ]),
                      ),
                      Text(a['usd_estimate'] == null ? '–' : usd((a['usd_estimate'] as num).toDouble()),
                          style: const TextStyle(fontWeight: FontWeight.w700)),
                    ]),
                  ),
                ],
              ]),
      ),
      const SizedBox(height: 10),
      const Text(
        'Read-only. Deposits and withdrawals are done in the Coinbase app; this app never moves money.',
        style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
      ),
      const SizedBox(height: 8),
      Align(
        alignment: Alignment.centerLeft,
        child: TextButton.icon(
          onPressed: _disconnect,
          icon: const Icon(Icons.link_off, color: AppColors.red, size: 18),
          label: const Text('Disconnect Coinbase', style: TextStyle(color: AppColors.red)),
        ),
      ),
    ];
  }

  Widget _paperCard() {
    final paper = (_wallet?['paper'] as Map?) ?? const {};
    final bal = (paper['balance_usd'] as num?)?.toDouble();
    return AppCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Expanded(child: Text('Bot paper balance', style: TextStyle(color: AppColors.muted))),
          const Tag('SIMULATED'),
        ]),
        const SizedBox(height: 6),
        Text(bal == null ? '–' : usd(bal), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        const Text('Used by the bot while it runs in paper mode. It is not money in your Coinbase account.',
            style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
      ]),
    );
  }
}

class _ConnectSheet extends StatefulWidget {
  const _ConnectSheet({required this.api});

  final ApiClient api;

  @override
  State<_ConnectSheet> createState() => _ConnectSheetState();
}

class _ConnectSheetState extends State<_ConnectSheet> {
  final _name = TextEditingController();
  final _key = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _err;

  @override
  void dispose() {
    _name.dispose();
    _key.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _err = null;
    });
    try {
      await widget.api.post('/coinbase/connection', {
        'key_name': _name.text.trim(),
        'private_key': _key.text,
        'password': _password.text,
      });
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
          const Text('Connect Coinbase', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          const Text(
            'Create a key at portal.cdp.coinbase.com → API keys → Secret API keys, with only View ticked and the '
            'ECDSA signature algorithm. Paste both parts here.',
            style: TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.4),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _name,
            enabled: !_busy,
            autocorrect: false,
            decoration: const InputDecoration(labelText: 'API key name', hintText: 'organizations/…/apiKeys/…'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _key,
            enabled: !_busy,
            autocorrect: false,
            enableSuggestions: false,
            minLines: 4,
            maxLines: 6,
            style: const TextStyle(fontFamily: 'monospace', fontSize: 12),
            decoration: const InputDecoration(
              labelText: 'Private key',
              hintText: '-----BEGIN EC PRIVATE KEY-----\n…\n-----END EC PRIVATE KEY-----',
              alignLabelWithHint: true,
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _password,
            enabled: !_busy,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Your app password, to confirm'),
          ),
          if (_err != null) ...[
            const SizedBox(height: 10),
            Text(_err!, style: const TextStyle(color: AppColors.red, fontSize: 13)),
          ],
          const SizedBox(height: 16),
          SizedBox(
            height: 50,
            child: FilledButton(
              onPressed: _busy ? null : _submit,
              child: _busy
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : const Text('Check and connect', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          ),
          const SizedBox(height: 10),
          const Text(
            'The key is checked with Coinbase and stored encrypted on the server, never on this phone. Keys that '
            'can trade or move money are refused.',
            style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
          ),
        ]),
      ),
    );
  }
}
