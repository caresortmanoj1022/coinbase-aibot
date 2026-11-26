import 'package:flutter/material.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';
import 'password_screen.dart';
import 'two_factor_screen.dart';

const holdOptions = <int, String>{
  15: '15 sec', 30: '30 sec', 60: '1 min', 120: '2 min', 300: '5 min', 900: '15 min', 3600: '1 hour', 14400: '4 hours', 86400: '1 day',
};

String holdLabel(int s) => holdOptions[s] ?? '$s s';

const instrumentLabels = {'btc_options': 'BTC options', 'btc_perp': 'BTC Perp (futures)'};
const orderLabels = {'market': 'Market', 'limit': 'Limit'};

double _num(dynamic v) => v == null ? 0 : double.parse(v.toString());

/// The bot's risk settings from the server. Everyone can see them; only the owner can change them, with their
/// password, and every change is written to the audit log and sent to the running engine.
class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key, required this.api, required this.owner, required this.active});

  final ApiClient api;
  final bool owner;
  final bool active;

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  Map<String, dynamic>? _data;
  String? _err;

  @override
  void initState() {
    super.initState();
    if (widget.active) _load();
  }

  @override
  void didUpdateWidget(SettingsScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _load();
  }

  Future<void> _load() async {
    try {
      final d = await widget.api.get('/settings');
      if (mounted) setState(() {
        _data = d;
        _err = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    }
  }

  Future<void> _edit() async {
    final r = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (_) => _EditSheet(api: widget.api, current: Map<String, dynamic>.from(_data!['settings'] as Map)),
    );
    if (r == null || !mounted) return;
    setState(() => _data = r);
    final changed = (r['changed'] as List?) ?? const [];
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(changed.isEmpty
          ? 'No changes'
          : r['sent_to_engine'] == true
              ? 'Settings saved and sent to the engine'
              : 'Settings saved (applied when the live engine is connected)'),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    if (d == null) {
      return Center(
        child: _err == null
            ? const CircularProgressIndicator()
            : Column(mainAxisSize: MainAxisSize.min, children: [
                Text(_err!, style: const TextStyle(color: AppColors.muted)),
                const SizedBox(height: 12),
                OutlinedButton(onPressed: _load, child: const Text('Try again')),
              ]),
      );
    }
    final s = d['settings'] as Map;
    Widget row(IconData icon, String k, String v, String sub) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 9),
          child: Row(children: [
            Icon(icon, size: 20, color: AppColors.accent),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(k, style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
                Text(v, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
              ]),
            ),
            if (sub.isNotEmpty) Text(sub, style: const TextStyle(color: AppColors.muted, fontSize: 11.5)),
          ]),
        );
    final updated = DateTime.tryParse('${d['updated_at'] ?? ''}')?.toLocal();
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 28), children: [
        AppCard(
          child: Column(children: [
            row(Icons.verified_outlined, 'AI confidence threshold', pct(_num(s['confidence_threshold']), digits: 1), 'trade only above this'),
            row(Icons.pie_chart_outline, 'Capital per trade', pct(_num(s['allocation_pct']), digits: 1), 'of latest balance'),
            row(Icons.shield_outlined, 'Stop loss per trade', pct(_num(s['stop_loss_pct']), digits: 1), ''),
            row(Icons.timer_outlined, 'Max holding period', holdLabel(_num(s['max_hold_seconds']).toInt()), 'after fill'),
            row(Icons.warning_amber_outlined, 'Daily loss limit', pct(_num(s['daily_loss_limit_pct']), digits: 0), 'then the bot stops'),
            row(Icons.show_chart, 'Instrument · order type',
                '${instrumentLabels[s['instrument']] ?? s['instrument']} · ${orderLabels[s['order_type']] ?? s['order_type']}', ''),
            row(Icons.layers_outlined, 'Open positions · leverage', 'Max 1 · 1×', 'fixed rule'),
            row(Icons.lock_outline, 'Live trading', 'Locked', 'paper only'),
          ]),
        ),
        const SizedBox(height: 14),
        if (widget.owner)
          SizedBox(
            height: 50,
            child: FilledButton.icon(
              onPressed: _edit,
              icon: const Icon(Icons.edit_outlined),
              label: const Text('Edit settings', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          )
        else
          const Text('Only the account owner can change these settings.', style: TextStyle(color: AppColors.muted)),
        const SizedBox(height: 10),
        SizedBox(
          height: 50,
          child: OutlinedButton.icon(
            onPressed: () async {
              await Navigator.of(context).push(MaterialPageRoute(builder: (_) => TwoFactorScreen(api: widget.api)));
              if (mounted) setState(() {});
            },
            icon: Icon(widget.api.twoFactorEnabled ? Icons.verified_user : Icons.shield_outlined),
            label: Text('Two-step login: ${widget.api.twoFactorEnabled ? 'ON' : 'OFF'}'),
          ),
        ),
        const SizedBox(height: 10),
        SizedBox(
          height: 50,
          child: OutlinedButton.icon(
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => PasswordScreen(api: widget.api))),
            icon: const Icon(Icons.password),
            label: const Text('Change password'),
          ),
        ),
        const SizedBox(height: 12),
        Text(
          '${updated == null ? '' : 'Last changed ${dateTime(updated.millisecondsSinceEpoch)}. '}'
          'Every change needs the owner\'s password and is recorded in the activity log. '
          '${d['engine_connected'] == true ? 'Changes are sent to the running bot straight away.' : 'The test server shows a recorded session, so changes are saved and applied when the live bot is connected.'}',
          style: const TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
        ),
      ]),
    );
  }
}

class _EditSheet extends StatefulWidget {
  const _EditSheet({required this.api, required this.current});

  final ApiClient api;
  final Map<String, dynamic> current;

  @override
  State<_EditSheet> createState() => _EditSheetState();
}

class _EditSheetState extends State<_EditSheet> {
  late final _conf = TextEditingController(text: _p(widget.current['confidence_threshold'], 1));
  late final _alloc = TextEditingController(text: _p(widget.current['allocation_pct'], 1));
  late final _stop = TextEditingController(text: _p(widget.current['stop_loss_pct'], 2));
  late final _daily = TextEditingController(text: _p(widget.current['daily_loss_limit_pct'], 1));
  final _password = TextEditingController();
  final _code = TextEditingController();
  bool _needCode = false;
  late int _hold = _num(widget.current['max_hold_seconds']).toInt();
  late String _instrument = '${widget.current['instrument']}';
  late String _order = '${widget.current['order_type']}';
  bool _busy = false;
  String? _err;

  /// Fraction → percent text without trailing zeros (0.97 → "97", 0.035 → "3.5").
  static String _p(dynamic v, int digits) {
    final s = (_num(v) * 100).toStringAsFixed(digits);
    return s.contains('.') ? s.replaceFirst(RegExp(r'\.?0+$'), '') : s;
  }

  @override
  void dispose() {
    for (final c in [_conf, _alloc, _stop, _daily, _password, _code]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    double? f(TextEditingController c) {
      final v = double.tryParse(c.text.trim());
      return v == null ? null : (v * 100).round() / 10000;
    }

    final values = [f(_conf), f(_alloc), f(_stop), f(_daily)];
    if (values.contains(null)) {
      setState(() => _err = 'Fill in every number.');
      return;
    }
    if (!holdOptions.containsKey(_hold)) _hold = 15;
    setState(() {
      _busy = true;
      _err = null;
    });
    try {
      final r = await widget.api.put('/settings', {
        'confidence_threshold': values[0], 'allocation_pct': values[1], 'stop_loss_pct': values[2],
        'daily_loss_limit_pct': values[3], 'max_hold_seconds': _hold, 'instrument': _instrument,
        'order_type': _order, 'password': _password.text,
        if (_code.text.trim().isNotEmpty) 'code': _code.text.trim(),
      });
      if (mounted) Navigator.pop(context, r);
    } on ApiException catch (e) {
      if (mounted) setState(() {
        _err = e.message;
        _needCode = _needCode || e.needsCode;
        _code.clear();
        if (!e.needsCode) _password.clear();
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _numField(TextEditingController c, String label, String hint) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextField(
          controller: c,
          enabled: !_busy,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: InputDecoration(labelText: label, suffixText: '%', helperText: hint, helperMaxLines: 2),
        ),
      );

  Widget _dropdown<T>(String label, T value, Map<T, String> items, ValueChanged<T> onChanged) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: DropdownButtonFormField<T>(
          initialValue: items.containsKey(value) ? value : items.keys.first,
          decoration: InputDecoration(labelText: label),
          dropdownColor: AppColors.surface2,
          items: [for (final e in items.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
          onChanged: _busy
              ? null
              : (v) {
                  if (v != null) setState(() => onChanged(v));
                },
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
          const Text('Edit risk settings', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
          const SizedBox(height: 16),
          _numField(_conf, 'AI confidence threshold', 'The bot only trades when the model is at least this confident. 50 to 99%.'),
          _numField(_alloc, 'Capital per trade', 'Share of the latest balance used for each trade. 1 to 25%.'),
          _numField(_stop, 'Stop loss per trade', 'The position is closed if it loses this much. 0.5 to 20%.'),
          _dropdown<int>('Max holding period', _hold, holdOptions, (v) => _hold = v),
          _numField(_daily, 'Daily loss limit', 'The bot stops for the day after losing this much. 1 to 50%.'),
          _dropdown<String>('Instrument', _instrument, instrumentLabels, (v) => _instrument = v),
          _dropdown<String>('Order type', _order,
              const {'market': 'Market (pays the spread)', 'limit': 'Limit (cheaper, may not fill)'}, (v) => _order = v),
          const Text('Fixed rules, not editable: no leverage, one open position at a time, live trading locked.',
              style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4)),
          const SizedBox(height: 12),
          TextField(
            controller: _password,
            enabled: !_busy,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Your password, to confirm'),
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
              onPressed: _busy ? null : _save,
              child: _busy
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : const Text('Save settings', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          ),
        ]),
      ),
    );
  }
}
