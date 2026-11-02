import 'package:intl/intl.dart';

final _usd = NumberFormat.currency(symbol: r'$', decimalDigits: 2);
final _dateTime = DateFormat('dd MMM yyyy, HH:mm:ss');
final _time = DateFormat('HH:mm:ss.SSS');

String usd(double? v, {bool signed = false}) {
  if (v == null) return '–';
  final s = _usd.format(v.abs());
  if (v < 0) return '-$s';
  return signed && v > 0 ? '+$s' : s;
}

String pct(double? v, {int digits = 1}) =>
    v == null ? '–' : '${(v * 100).toStringAsFixed(digits)}%';

String btc(double? v) => v == null ? '–' : '${v.toStringAsFixed(4)} BTC';

String dateTime(int? ms) =>
    ms == null ? '–' : _dateTime.format(DateTime.fromMillisecondsSinceEpoch(ms));

String timeMs(int? ms) =>
    ms == null ? '–' : _time.format(DateTime.fromMillisecondsSinceEpoch(ms));

String duration(num? ms) {
  if (ms == null) return '–';
  if (ms < 1000) return '${ms.round()} ms';
  return '${(ms / 1000).toStringAsFixed(2)} s';
}

String label(String? s) {
  if (s == null || s.isEmpty) return '–';
  final t = s.replaceAll('_', ' ');
  return t[0].toUpperCase() + t.substring(1);
}
