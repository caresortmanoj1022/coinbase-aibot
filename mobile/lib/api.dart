import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

/// The app's server. The Coinbase key and all trading logic live there; the phone only holds a login token.
/// Override at build time with --dart-define=SERVER_URL=https://example.com/path
const serverUrl = String.fromEnvironment('SERVER_URL', defaultValue: 'https://testcaresortwork.co.in/coinbase-aiboat');

class ApiException implements Exception {
  ApiException(this.message, {this.status = 0, this.body = const {}});

  final String message;
  final int status;
  final Map<String, dynamic> body;

  bool get unauthorised => status == 401;

  /// The server wants the 6-digit code from the authenticator app (two-step login).
  bool get needsCode => body['two_factor_required'] == true || (body['errors'] is Map && (body['errors'] as Map).containsKey('code'));

  @override
  String toString() => message;
}

/// Thin JSON client for the server's /api/v1 endpoints, with Bearer-token auth.
class ApiClient {
  ApiClient({http.Client? client, String? baseUrl})
      : _http = client ?? http.Client(),
        _base = '${(baseUrl ?? serverUrl).replaceAll(RegExp(r'/+$'), '')}/api/v1';

  final http.Client _http;
  final String _base;
  String? token;

  /// Whether the signed-in user has two-step login on, so forms can ask for the code up front.
  bool twoFactorEnabled = false;

  /// Called when the server says the login has expired, so the app can return to the sign-in screen.
  void Function()? onUnauthorised;

  Future<Map<String, dynamic>> get(String path) => _send('GET', path);
  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) => _send('POST', path, body);
  Future<Map<String, dynamic>> put(String path, Map<String, dynamic> body) => _send('PUT', path, body);
  Future<Map<String, dynamic>> delete(String path) => _send('DELETE', path);

  Future<Map<String, dynamic>> _send(String method, String path, [Map<String, dynamic>? body]) async {
    final req = http.Request(method, Uri.parse('$_base$path'))
      ..headers['Accept'] = 'application/json';
    if (token != null) req.headers['Authorization'] = 'Bearer $token';
    if (body != null) {
      req.headers['Content-Type'] = 'application/json';
      req.body = jsonEncode(body);
    }

    http.Response res;
    try {
      res = await http.Response.fromStream(await _http.send(req).timeout(const Duration(seconds: 20)));
    } on TimeoutException {
      throw ApiException('The server took too long to answer. Check your internet and try again.');
    } on SocketException {
      throw ApiException('No connection to the server. Check your internet and try again.');
    } on http.ClientException {
      throw ApiException('No connection to the server. Check your internet and try again.');
    }

    Map<String, dynamic> json = const {};
    if (res.body.isNotEmpty) {
      try {
        final decoded = jsonDecode(res.body);
        if (decoded is Map<String, dynamic>) json = decoded;
      } on FormatException {
        // Not JSON (e.g. a hosting error page): handled by the status check below.
      }
    }
    if (res.statusCode >= 200 && res.statusCode < 300) return json;

    if (res.statusCode == 401 && token != null) onUnauthorised?.call();
    throw ApiException(errorMessage(res.statusCode, json), status: res.statusCode, body: json);
  }

  /// The most useful message from a Laravel error response.
  static String errorMessage(int status, Map<String, dynamic> json) {
    final errors = json['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return first.first.toString();
    }
    final message = json['message'];
    if (message is String && message.isNotEmpty) {
      return status == 401 && message == 'Unauthenticated.' ? 'Your login has expired. Please sign in again.' : message;
    }
    return switch (status) {
      401 => 'Your login has expired. Please sign in again.',
      403 => 'Only the account owner can do this.',
      429 => 'Too many attempts. Wait a minute and try again.',
      >= 500 => 'The server had a problem ($status). Try again in a moment.',
      _ => 'Request failed ($status).',
    };
  }
}
