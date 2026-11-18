import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

/// The "6-digit code from your authenticator app" box used by the sign-in screen and sensitive forms.
Widget codeField(TextEditingController c, {bool enabled = true, bool autofocus = false, String? helper}) => TextField(
      controller: c,
      enabled: enabled,
      autofocus: autofocus,
      keyboardType: TextInputType.visiblePassword,
      autocorrect: false,
      enableSuggestions: false,
      autofillHints: const [AutofillHints.oneTimeCode],
      decoration: InputDecoration(
        labelText: '6-digit code from your authenticator app',
        helperText: helper,
        prefixIcon: const Icon(Icons.pin_outlined),
      ),
    );

/// Two-step login: an authenticator-app code on top of the password, for signing in and for sensitive
/// changes (risk settings, Coinbase key, and later live trading).
class TwoFactorScreen extends StatefulWidget {
  const TwoFactorScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<TwoFactorScreen> createState() => _TwoFactorScreenState();
}

enum _Step { status, password, scan, codes }

class _TwoFactorScreenState extends State<TwoFactorScreen> {
  Map<String, dynamic>? _status;
  _Step _step = _Step.status;
  Map<String, dynamic>? _setup;
  List<String> _codes = const [];
  final _password = TextEditingController();
  final _code = TextEditingController();
  bool _busy = false;
  String? _err;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final s = await widget.api.get('/auth/two-factor');
      widget.api.twoFactorEnabled = s['enabled'] == true;
      if (mounted) setState(() => _status = s);
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    }
  }

  Future<void> _run(Future<void> Function() action) async {
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _err = null;
    });
    try {
      await action();
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _start() => _run(() async {
        final r = await widget.api.post('/auth/two-factor/setup', {'password': _password.text});
        _password.clear();
        _code.clear();
        setState(() {
          _setup = r;
          _step = _Step.scan;
        });
      });

  Future<void> _confirm() => _run(() async {
        final r = await widget.api.post('/auth/two-factor/confirm', {'code': _code.text.trim()});
        widget.api.twoFactorEnabled = true;
        _code.clear();
        setState(() {
          _codes = [for (final c in (r['recovery_codes'] as List)) '$c'];
          _step = _Step.codes;
        });
      });

  Future<void> _ownerAction(String path, String title, String okLabel) async {
    final password = TextEditingController();
    final code = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surface,
        title: Text(title),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: password, obscureText: true, decoration: const InputDecoration(labelText: 'Your password')),
          const SizedBox(height: 10),
          codeField(code),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(okLabel)),
        ],
      ),
    );
    final body = {'password': password.text, 'code': code.text.trim()};
    password.dispose();
    code.dispose();
    if (ok != true || !mounted) return;
    await _run(() async {
      final r = await widget.api.post(path, body);
      if (r['recovery_codes'] is List) {
        setState(() {
          _codes = [for (final c in (r['recovery_codes'] as List)) '$c'];
          _step = _Step.codes;
        });
      } else {
        widget.api.twoFactorEnabled = false;
        if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Two-step login turned off')));
        await _load();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Two-step login')),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 28), children: [
          ...switch (_step) {
            _Step.status => _statusView(),
            _Step.password => _passwordView(),
            _Step.scan => _scanView(),
            _Step.codes => _codesView(),
          },
          if (_err != null) ...[
            const SizedBox(height: 12),
            Text(_err!, style: const TextStyle(color: AppColors.red, fontSize: 13.5)),
          ],
        ]),
      ),
    );
  }

  Widget _button(String label, VoidCallback? onPressed, {bool primary = true}) => SizedBox(
        height: 50,
        child: primary
            ? FilledButton(
                onPressed: _busy ? null : onPressed,
                child: _busy
                    ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                    : Text(label, style: const TextStyle(fontWeight: FontWeight.w700)))
            : OutlinedButton(onPressed: _busy ? null : onPressed, child: Text(label)),
      );

  static const _muted = TextStyle(color: AppColors.muted, fontSize: 13, height: 1.45);

  List<Widget> _statusView() {
    final s = _status;
    if (s == null) return [if (_err == null) const Center(child: Padding(padding: EdgeInsets.all(40), child: CircularProgressIndicator()))];
    final on = s['enabled'] == true;
    return [
      AppCard(
        child: Row(children: [
          Icon(on ? Icons.verified_user : Icons.shield_outlined, size: 34, color: on ? AppColors.green : AppColors.muted),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(on ? 'Two-step login is ON' : 'Two-step login is OFF',
                  style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text(on ? '${s['recovery_codes_left']} recovery codes left' : 'Recommended. Required before live trading.', style: _muted),
            ]),
          ),
        ]),
      ),
      const SizedBox(height: 14),
      const Text(
        'With two-step login, signing in, changing risk settings and connecting Coinbase need a 6-digit code '
        'from an authenticator app on your phone as well as your password. Someone who learns your password '
        'still cannot get in.',
        style: _muted,
      ),
      const SizedBox(height: 18),
      if (on) ...[
        _button('Make new recovery codes', () => _ownerAction('/auth/two-factor/recovery-codes', 'New recovery codes', 'Make new codes'),
            primary: false),
        const SizedBox(height: 10),
        _button('Turn off', () => _ownerAction('/auth/two-factor/disable', 'Turn off two-step login', 'Turn off'), primary: false),
      ] else
        _button('Turn on', () => setState(() => _step = _Step.password)),
    ];
  }

  List<Widget> _passwordView() => [
        const Text('Step 1 of 3', style: _muted),
        const SizedBox(height: 4),
        const Text('Install an authenticator app', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        const Text('From the Play Store, install Google Authenticator or Microsoft Authenticator. Then enter your password here.',
            style: _muted),
        const SizedBox(height: 16),
        TextField(
          controller: _password,
          enabled: !_busy,
          obscureText: true,
          onSubmitted: (_) => _start(),
          decoration: const InputDecoration(labelText: 'Your password'),
        ),
        const SizedBox(height: 16),
        _button('Continue', _start),
      ];

  List<Widget> _scanView() {
    final key = '${_setup?['secret'] ?? ''}';
    return [
      const Text('Step 2 of 3', style: _muted),
      const SizedBox(height: 4),
      const Text('Add the key to the app', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
      const SizedBox(height: 8),
      const Text(
        'In the authenticator app tap +, choose "Enter a setup key", type any name (e.g. BTC Bot) and copy in this key. '
        'Choose "Time based" if asked.',
        style: _muted,
      ),
      const SizedBox(height: 14),
      AppCard(
        child: Row(children: [
          Expanded(
            child: SelectableText(key,
                style: const TextStyle(fontFamily: 'monospace', fontSize: 16, fontWeight: FontWeight.w700, letterSpacing: 1)),
          ),
          IconButton(
            tooltip: 'Copy',
            icon: const Icon(Icons.copy),
            onPressed: () {
              Clipboard.setData(ClipboardData(text: key.replaceAll(' ', '')));
              ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Key copied')));
            },
          ),
        ]),
      ),
      const SizedBox(height: 18),
      const Text('Step 3 of 3: enter the 6-digit code the app now shows', style: TextStyle(fontWeight: FontWeight.w700)),
      const SizedBox(height: 10),
      codeField(_code, enabled: !_busy),
      const SizedBox(height: 16),
      _button('Turn on', _confirm),
    ];
  }

  List<Widget> _codesView() => [
        const Text('Save your recovery codes', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        const Text(
          'If you lose your phone, each of these codes signs you in once instead of the 6-digit code. '
          'Write them down or keep them somewhere safe. They are not shown again.',
          style: _muted,
        ),
        const SizedBox(height: 14),
        AppCard(
          child: Wrap(spacing: 18, runSpacing: 10, children: [
            for (final c in _codes)
              Text(c, style: const TextStyle(fontFamily: 'monospace', fontSize: 15.5, fontWeight: FontWeight.w700)),
          ]),
        ),
        const SizedBox(height: 10),
        _button('Copy all', () {
          Clipboard.setData(ClipboardData(text: _codes.join('\n')));
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Recovery codes copied')));
        }, primary: false),
        const SizedBox(height: 10),
        _button('I have saved them', () {
          setState(() {
            _step = _Step.status;
            _codes = const [];
          });
          _load();
        }),
      ];
}
