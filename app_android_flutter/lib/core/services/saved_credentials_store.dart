import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SavedCredentials {
  const SavedCredentials({required this.username, required this.password});

  final String username;
  final String password;
}

class SavedCredentialsStore {
  static const _keyPrefix = 'forgenex_mobile_credentials_v1_';

  final FlutterSecureStorage _storage;

  SavedCredentialsStore({FlutterSecureStorage? storage})
      : _storage = storage ?? const FlutterSecureStorage();

  Future<SavedCredentials?> load(String destinationId) async {
    final raw = await _storage.read(key: '$_keyPrefix$destinationId');
    if (raw == null) return null;
    try {
      final value = jsonDecode(raw);
      if (value is! Map || value['username'] is! String || value['password'] is! String) {
        return null;
      }
      return SavedCredentials(
        username: value['username'] as String,
        password: value['password'] as String,
      );
    } catch (_) {
      return null;
    }
  }

  Future<void> save(String destinationId, SavedCredentials credentials) =>
      _storage.write(
        key: '$_keyPrefix$destinationId',
        value: jsonEncode({
          'username': credentials.username,
          'password': credentials.password,
        }),
      );

  Future<void> clear(String destinationId) =>
      _storage.delete(key: '$_keyPrefix$destinationId');
}
