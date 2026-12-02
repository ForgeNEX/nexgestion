import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../models/session_data.dart';

typedef CachedValueReader = Future<String?> Function(String key);
typedef CachedValueWriter = Future<void> Function(String key, String value);

class CachedCollectionSnapshot {
  const CachedCollectionSnapshot({required this.items, this.savedAt});

  final List<Map<String, dynamic>> items;
  final DateTime? savedAt;
}

class CachedCollectionLoad<T> {
  const CachedCollectionLoad({
    required this.items,
    this.isCached = false,
    this.savedAt,
  });

  final List<T> items;
  final bool isCached;
  final DateTime? savedAt;
}

/// Small encrypted snapshots used only when the network is unavailable.
class CachedCollectionStore {
  const CachedCollectionStore({
    FlutterSecureStorage? storage,
    CachedValueReader? reader,
    CachedValueWriter? writer,
    this.useMemoryCache = true,
  }) : _storage = storage ?? const FlutterSecureStorage(),
       _reader = reader,
       _writer = writer;

  final FlutterSecureStorage _storage;
  final CachedValueReader? _reader;
  final CachedValueWriter? _writer;
  final bool useMemoryCache;
  static final Map<String, CachedCollectionSnapshot> _memorySnapshots = {};
  static const maxMemorySnapshots = 48;
  static const maxSnapshotAge = Duration(days: 7);
  static const maxEncodedBytes = 262144;

  Future<void> write(
    SessionData session,
    String collection,
    List<Map<String, dynamic>> items,
  ) async {
    final key = _key(session, collection);
    final savedAt = DateTime.now();
    try {
      final value = jsonEncode({
        'saved_at': savedAt.toUtc().toIso8601String(),
        'items': items,
      });
      if (utf8.encode(value).length > maxEncodedBytes) return;
      if (useMemoryCache) {
        _memorySnapshots.remove(key);
        _memorySnapshots[key] = CachedCollectionSnapshot(
          items: items,
          savedAt: savedAt,
        );
        while (_memorySnapshots.length > maxMemorySnapshots) {
          _memorySnapshots.remove(_memorySnapshots.keys.first);
        }
      }
      final writer = _writer;
      if (writer != null) {
        await writer(key, value);
      } else {
        await _storage.write(key: key, value: value);
      }
    } catch (_) {}
  }

  Future<List<Map<String, dynamic>>> read(
    SessionData session,
    String collection,
  ) async => (await readSnapshot(session, collection))?.items ?? const [];

  Future<CachedCollectionSnapshot?> readSnapshot(
    SessionData session,
    String collection,
  ) async {
    final key = _key(session, collection);
    if (useMemoryCache) {
      final inMemory = _memorySnapshots[key];
      if (inMemory != null) {
        if (_isFresh(inMemory.savedAt)) {
          _memorySnapshots.remove(key);
          _memorySnapshots[key] = inMemory;
          return inMemory;
        }
        _memorySnapshots.remove(key);
      }
    }

    String? raw;
    try {
      final reader = _reader;
      raw = reader != null ? await reader(key) : await _storage.read(key: key);
    } catch (_) {
      return null;
    }
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      final items = decoded is Map ? decoded['items'] : null;
      if (items is! List) return null;
      final savedAt = decoded is Map
          ? DateTime.tryParse(decoded['saved_at']?.toString() ?? '')?.toLocal()
          : null;
      if (!_isFresh(savedAt)) return null;
      return CachedCollectionSnapshot(
        items: items
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false),
        savedAt: savedAt,
      );
    } catch (_) {
      return null;
    }
  }

  bool _isFresh(DateTime? savedAt) {
    if (savedAt == null) return false;
    final age = DateTime.now().difference(savedAt);
    return !age.isNegative && age <= maxSnapshotAge;
  }

  String _key(SessionData session, String collection) {
    final identity = base64Url
        .encode(
          utf8.encode(
            '${session.destinationId}|${session.audience}|${session.userId}|${session.crmUrl.trim().toLowerCase()}|${session.email.trim().toLowerCase()}',
          ),
        )
        .replaceAll('=', '');
    return 'collection_v2_${collection}_$identity';
  }
}
