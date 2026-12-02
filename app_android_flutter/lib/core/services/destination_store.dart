import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../models/crm_destination.dart';
import '../network/crm_api.dart';

class DestinationStore {
  static const _destinationsKey = 'forgenex_mobile_destinations_v1';
  static const _activeDestinationKey = 'forgenex_mobile_active_destination_v1';

  Future<List<CrmDestination>> loadAll() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_destinationsKey);
    if (raw == null || raw.isEmpty) return const [];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! List) return const [];
      final destinations = <CrmDestination>[];
      var migrated = false;
      for (final item in decoded.whereType<Map>()) {
        try {
          final rawDestination = Map<String, dynamic>.from(item);
          final destination = CrmDestination.fromJson(rawDestination);
          final normalizedUrl = CrmApi.normalizeDestinationUrl(destination.crmUrl);
          if (destination.id.isNotEmpty && normalizedUrl.isNotEmpty) {
            migrated = migrated ||
                normalizedUrl != destination.crmUrl ||
                rawDestination['audience']?.toString() !=
                    destination.audience.storageValue;
            destinations.add(
              CrmDestination(
                id: destination.id,
                label: destination.label,
                crmUrl: normalizedUrl,
                audience: destination.audience,
              ),
            );
          }
        } on FormatException {
          continue;
        }
      }
      if (migrated) {
        await prefs.setString(
          _destinationsKey,
          jsonEncode(
            destinations.map((item) => item.toJson()).toList(growable: false),
          ),
        );
      }
      return destinations;
    } catch (_) {
      return const [];
    }
  }

  Future<CrmDestination?> loadActive() async {
    final prefs = await SharedPreferences.getInstance();
    final activeId = prefs.getString(_activeDestinationKey);
    if (activeId == null || activeId.isEmpty) return null;
    final destinations = await loadAll();
    for (final destination in destinations) {
      if (destination.id == activeId) return destination;
    }
    return null;
  }

  Future<void> saveAll(List<CrmDestination> destinations, {String? activeId}) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(
      _destinationsKey,
      jsonEncode(destinations.map((item) => item.toJson()).toList(growable: false)),
    );
    final nextActiveId = activeId ?? (await loadActive())?.id;
    if (nextActiveId == null || !destinations.any((item) => item.id == nextActiveId)) {
      await prefs.remove(_activeDestinationKey);
    } else {
      await prefs.setString(_activeDestinationKey, nextActiveId);
    }
  }

  Future<void> setActive(String destinationId) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_activeDestinationKey, destinationId);
  }
}
