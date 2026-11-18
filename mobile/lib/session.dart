import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'api.dart';

class AppUser {
  const AppUser({required this.id, required this.name, required this.email, required this.role, this.twoFactorEnabled = false});

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: (j['id'] as num).toInt(),
        name: j['name'] as String? ?? '',
        email: j['email'] as String? ?? '',
        role: j['role'] as String? ?? 'viewer',
        twoFactorEnabled: j['two_factor_enabled'] == true,
      );

  final int id;
  final String name;
  final String email;
  final String role;
  final bool twoFactorEnabled;

  bool get isOwner => role == 'owner';

  AppUser withTwoFactor(bool on) => AppUser(id: id, name: name, email: email, role: role, twoFactorEnabled: on);
}

/// The signed-in user. The login token is kept in the phone's secure storage (Android Keystore / iOS
/// Keychain), so the app stays signed in until the token expires (12 hours) or the user signs out.
class AppSession extends ChangeNotifier {
  AppSession({ApiClient? api, FlutterSecureStorage? storage})
      : api = api ?? ApiClient(),
        _storage = storage ?? const FlutterSecureStorage() {
    this.api.onUnauthorised = _expired;
  }

  static const _tokenKey = 'api_token';

  final ApiClient api;
  final FlutterSecureStorage _storage;
  AppUser? user;
  bool restoring = true;
  String? notice;

  bool get signedIn => user != null;

  /// Reuses a saved login if the server still accepts it.
  Future<void> restore() async {
    try {
      final saved = await _storage.read(key: _tokenKey);
      if (saved != null) {
        api.token = saved;
        user = AppUser.fromJson(await api.get('/auth/me'));
        api.twoFactorEnabled = user!.twoFactorEnabled;
      }
    } catch (_) {
      api.token = null;
      user = null;
    }
    restoring = false;
    notifyListeners();
  }

  /// [code] is the authenticator-app code (or a recovery code) when two-step login is on.
  Future<void> login(String email, String password, {String? code}) async {
    final r = await api.post('/auth/login', {
      'email': email.trim(),
      'password': password,
      if (code != null && code.trim().isNotEmpty) 'code': code.trim(),
      'device_name': 'mobile-app',
    });
    api.token = r['token'] as String;
    user = AppUser.fromJson(r['user'] as Map<String, dynamic>);
    api.twoFactorEnabled = user!.twoFactorEnabled;
    notice = null;
    await _storage.write(key: _tokenKey, value: api.token);
    notifyListeners();
  }

  /// Two-step login was switched on or off in the app.
  void setTwoFactor(bool on) {
    if (user == null) return;
    user = user!.withTwoFactor(on);
    api.twoFactorEnabled = on;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      if (api.token != null) await api.post('/auth/logout');
    } catch (_) {
      // Signing out locally is enough if the server cannot be reached.
    }
    await _clear();
  }

  void _expired() {
    notice = 'Your login has expired. Please sign in again.';
    _clear();
  }

  Future<void> _clear() async {
    api.token = null;
    api.twoFactorEnabled = false;
    user = null;
    await _storage.delete(key: _tokenKey);
    notifyListeners();
  }
}
