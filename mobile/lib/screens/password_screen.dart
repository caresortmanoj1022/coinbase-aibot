import 'package:flutter/material.dart';

import '../api.dart';
import '../theme.dart';
import 'two_factor_screen.dart';

/// Change the signed-in user's own password. Other devices are signed out; this phone stays signed in.
class PasswordScreen extends StatefulWidget {
  const PasswordScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<PasswordScreen> createState() => _PasswordScreenState();
}

class _PasswordScreenState extends State<PasswordScreen> {
  final _current = TextEditingController();
  final _new = TextEditingController();
  final _again = TextEditingController();
  final _code = TextEditingController();
  bool _needCode = false;
  bool _busy = false;
  bool _obscure = true;
  String? _err;

  @override
  void dispose() {
    for (final c in [_current, _new, _again, _code]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    if (_new.text != _again.text) {
      setState(() => _err = 'The two new passwords are not the same.');
      return;
    }
    setState(() {
      _busy = true;
      _err = null;
    });
    try {
      final r = await widget.api.post('/auth/password', {
        'current_password': _current.text,
        'password': _new.text,
        'password_confirmation': _again.text,
        if (_code.text.trim().isNotEmpty) 'code': _code.text.trim(),
      });
      if (!mounted) return;
      final others = (r['other_devices_signed_out'] as num?)?.toInt() ?? 0;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(others > 0 ? 'Password changed. $others other device(s) signed out.' : 'Password changed')));
      Navigator.pop(context);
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

  Widget _field(TextEditingController c, String label, {String? helper, List<String> hints = const []}) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextField(
          controller: c,
          enabled: !_busy,
          obscureText: _obscure,
          autocorrect: false,
          enableSuggestions: false,
          autofillHints: hints,
          decoration: InputDecoration(labelText: label, helperText: helper),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Change password'),
        actions: [
          IconButton(
            tooltip: _obscure ? 'Show passwords' : 'Hide passwords',
            icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
            onPressed: () => setState(() => _obscure = !_obscure),
          ),
        ],
      ),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 28), children: [
          _field(_current, 'Current password', hints: const [AutofillHints.password]),
          _field(_new, 'New password',
              helper: 'At least 10 characters, with letters and numbers.', hints: const [AutofillHints.newPassword]),
          _field(_again, 'New password again', hints: const [AutofillHints.newPassword]),
          if (widget.api.twoFactorEnabled || _needCode) ...[
            codeField(_code, enabled: !_busy),
            const SizedBox(height: 12),
          ],
          if (_err != null) ...[
            Text(_err!, style: const TextStyle(color: AppColors.red, fontSize: 13.5)),
            const SizedBox(height: 12),
          ],
          SizedBox(
            height: 50,
            child: FilledButton(
              onPressed: _busy ? null : _save,
              child: _busy
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : const Text('Change password', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          ),
          const SizedBox(height: 12),
          const Text('Your other phones and computers are signed out; this phone stays signed in.',
              style: TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.4)),
        ]),
      ),
    );
  }
}
