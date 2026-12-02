import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/models/session_data.dart';

class NoteDraftStore {
  static const _prefix = 'forgenex_note_draft_v2_';
  static const _legacyPrefix = 'forgenex_note_draft_';

  final FlutterSecureStorage _storage;
  Future<void> _pendingWrite = Future<void>.value();
  bool _legacyPurged = false;

  NoteDraftStore({FlutterSecureStorage? storage})
      : _storage = storage ?? const FlutterSecureStorage();

  Future<void> purgeLegacy() => _purgeLegacy();

  Future<void> save(SessionData session, String scope, String title, String content) {
    final operation = _pendingWrite.then((_) async {
      await _purgeLegacy();
      await _storage.write(
        key: _key(session, scope),
        value: jsonEncode({'title': title, 'content': content}),
      );
    });
    _pendingWrite = operation.catchError((Object _) {});
    return operation;
  }

  Future<({String title, String content})> load(SessionData session, String scope) async {
    await _purgeLegacy();
    final raw = await _storage.read(key: _key(session, scope));
    if (raw == null) return (title: '', content: '');
    try {
      final value = jsonDecode(raw);
      return value is Map
          ? (title: '${value['title'] ?? ''}', content: '${value['content'] ?? ''}')
          : (title: '', content: '');
    } catch (_) {
      return (title: '', content: '');
    }
  }

  Future<void> clear(SessionData session, String scope) {
    final operation = _pendingWrite.then((_) =>
        _storage.delete(key: _key(session, scope)));
    _pendingWrite = operation.catchError((Object _) {});
    return operation;
  }

  String _key(SessionData session, String scope) {
    final identity = '${session.destinationId}|${session.crmUrl.trim().toLowerCase()}|'
        '${session.audience}|${session.userId}|${session.email.trim().toLowerCase()}|$scope';
    return '$_prefix${sha256.convert(utf8.encode(identity))}';
  }

  Future<void> _purgeLegacy() async {
    if (_legacyPurged) return;
    final prefs = await SharedPreferences.getInstance();
    for (final key in prefs.getKeys().where((key) =>
        key.startsWith(_legacyPrefix) && !key.startsWith(_prefix))) {
      await prefs.remove(key);
    }
    _legacyPurged = true;
  }
}
