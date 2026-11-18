import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';
import 'two_factor_screen.dart';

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
  Map<String, dynamic>? _check;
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
      Map<String, dynamic>? check;
      String? walletErr;
      try {
        wallet = await api.get('/wallet');
      } on ApiException catch (e) {
        walletErr = e.message;
      }
      try {
        check = await api.get('/coinbase/account-check');
      } on ApiException {
        check = null; // older server without the check
      }
      if (!mounted) return;
      setState(() {
        _conn = conn;
        _check = check;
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

  void _openAccount(Map<String, dynamic> account) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (_) => AccountSheet(api: api, account: account),
    );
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

  /// The once-a-minute check of the real Coinbase account: (text, all good?).
  (String, bool)? _checkLine() {
    final c = _check;
    return switch (c?['status']) {
      'ok' => ('Account check: no real BTC Perp positions or orders, as expected', true),
      'mismatch' => ('${c!['message']}', false),
      'failed' => ('Account check could not read Coinbase: ${c!['message']}', false),
      _ => null,
    };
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
          if (_checkLine() case final line?) ...[
            const SizedBox(height: 8),
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Icon(line.$2 ? Icons.check_circle_outline : Icons.warning_amber_rounded,
                  size: 16, color: line.$2 ? AppColors.green : AppColors.amber),
              const SizedBox(width: 6),
              Expanded(
                  child: Text(line.$1,
                      style: TextStyle(color: line.$2 ? const Color(0xFFAAB6CF) : AppColors.amber, fontSize: 12, height: 1.35))),
            ]),
          ],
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
                  InkWell(
                    onTap: () => _openAccount(a),
                    child: Padding(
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
                      const Icon(Icons.chevron_right, color: AppColors.muted),
                    ]),
                  ),
                  ),
                ],
              ]),
      ),
      const SizedBox(height: 10),
      const Text(
        'Tap an asset to see your deposit address and recent activity. Read-only: withdrawals are done in the '
        'Coinbase app; this app never moves money.',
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
  final _code = TextEditingController();
  bool _needCode = false;
  bool _busy = false;
  String? _err;

  @override
  void dispose() {
    _name.dispose();
    _key.dispose();
    _password.dispose();
    _code.dispose();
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
        if (_code.text.trim().isNotEmpty) 'code': _code.text.trim(),
      });
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _err = e.message;
          _needCode = _needCode || e.needsCode;
          _code.clear();
        });
      }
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
          if (widget.api.twoFactorEnabled || _needCode) ...[
            const SizedBox(height: 12),
            codeField(_code, enabled: !_busy),
          ],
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

/// One Coinbase asset: the owner's own deposit addresses (with QR codes) and recent deposits / withdrawals.
class AccountSheet extends StatefulWidget {
  const AccountSheet({super.key, required this.api, required this.account});

  final ApiClient api;
  final Map<String, dynamic> account;

  @override
  State<AccountSheet> createState() => _AccountSheetState();
}

class _AccountSheetState extends State<AccountSheet> {
  List<Map<String, dynamic>>? _addresses;
  List<Map<String, dynamic>>? _txs;
  String? _addrErr;
  String? _txErr;

  String get _id => '${widget.account['id']}';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await widget.api.get('/wallet/$_id/addresses');
      _addresses = ((r['addresses'] as List?) ?? const []).cast<Map<String, dynamic>>();
    } on ApiException catch (e) {
      _addrErr = e.message;
    }
    if (mounted) setState(() {});
    try {
      final r = await widget.api.get('/wallet/$_id/transactions');
      _txs = ((r['transactions'] as List?) ?? const []).cast<Map<String, dynamic>>();
    } on ApiException catch (e) {
      _txErr = e.message;
    }
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final a = widget.account;
    final code = '${a['code']}';
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.85,
      maxChildSize: 0.95,
      builder: (context, scroll) => ListView(controller: scroll, padding: const EdgeInsets.fromLTRB(20, 18, 20, 28), children: [
        Text('${a['name']}', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
        Text('${a['balance']} $code', style: const TextStyle(color: AppColors.muted)),
        SectionTitle('Deposit address'),
        if (_addresses == null && _addrErr == null)
          const Center(child: Padding(padding: EdgeInsets.all(20), child: CircularProgressIndicator()))
        else if (_addrErr != null)
          Text(_addrErr!, style: const TextStyle(color: AppColors.amber))
        else if (_addresses!.isEmpty)
          Text('No deposit address yet. Create one in the Coinbase app (Receive → $code); it will show here.',
              style: const TextStyle(color: AppColors.muted, height: 1.4))
        else
          for (final ad in _addresses!.take(3)) _address(ad, code),
        SectionTitle('Recent activity'),
        if (_txs == null && _txErr == null)
          const Center(child: Padding(padding: EdgeInsets.all(20), child: CircularProgressIndicator()))
        else if (_txErr != null)
          Text(_txErr!, style: const TextStyle(color: AppColors.amber))
        else if (_txs!.isEmpty)
          const Text('No deposits or withdrawals yet.', style: TextStyle(color: AppColors.muted))
        else
          for (final t in _txs!.take(20))
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(label('${t['type'] ?? ''}'), style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text(
                      '${(t['created_at'] as String?)?.substring(0, 10) ?? ''} · ${label('${t['status'] ?? ''}')}',
                      style: const TextStyle(color: AppColors.muted, fontSize: 12),
                    ),
                  ]),
                ),
                Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                  Text('${t['amount'] ?? ''} ${t['currency'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                  if (t['native_amount'] != null)
                    Text('${t['native_amount']} ${t['native_currency'] ?? ''}',
                        style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                ]),
              ]),
            ),
      ]),
    );
  }

  Widget _address(Map<String, dynamic> ad, String code) {
    final address = '${ad['address']}';
    final network = ad['network'] as String?;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: AppCard(
        child: Column(children: [
          Container(
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
            child: QrImageView(data: address, size: 180, backgroundColor: Colors.white),
          ),
          const SizedBox(height: 12),
          SelectableText(address, textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'monospace', fontSize: 13)),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: () {
              Clipboard.setData(ClipboardData(text: address));
              ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Address copied')));
            },
            icon: const Icon(Icons.copy, size: 18),
            label: const Text('Copy address'),
          ),
          const SizedBox(height: 6),
          Text(
            'Send only $code${network == null ? '' : ' on the ${label(network)} network'} to this address. '
            'Always check the address in the Coinbase app before sending a large amount.',
            textAlign: TextAlign.center,
            style: const TextStyle(color: AppColors.amber, fontSize: 12, height: 1.4),
          ),
        ]),
      ),
    );
  }
}
