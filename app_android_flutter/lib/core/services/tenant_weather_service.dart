import 'dart:convert';

import 'package:http/http.dart' as http;

class TenantWeather {
  const TenantWeather({required this.temperature, required this.weatherCode});

  final double temperature;
  final int weatherCode;
}

class TenantWeatherService {
  static const _timeout = Duration(seconds: 5);
  static final Map<String, TenantWeather?> _cache = {};

  Future<TenantWeather?> loadForCity(String city) async {
    final normalized = city.trim();
    if (normalized.isEmpty) return null;
    if (_cache.containsKey(normalized)) return _cache[normalized];

    try {
      final geocoding = await http
          .get(
            Uri.https('geocoding-api.open-meteo.com', '/v1/search', {
              'name': normalized,
              'count': '1',
              'language': 'es',
            }),
          )
          .timeout(_timeout);
      final places = jsonDecode(geocoding.body) as Map<String, dynamic>;
      final results = places['results'];
      if (geocoding.statusCode != 200 || results is! List || results.isEmpty) {
        return _cache[normalized] = null;
      }
      final place = Map<String, dynamic>.from(results.first as Map);
      final latitude = place['latitude']?.toString();
      final longitude = place['longitude']?.toString();
      if (latitude == null || longitude == null) return _cache[normalized] = null;

      final forecast = await http
          .get(
            Uri.https('api.open-meteo.com', '/v1/forecast', {
              'latitude': latitude,
              'longitude': longitude,
              'current': 'temperature_2m,weather_code',
            }),
          )
          .timeout(_timeout);
      final payload = jsonDecode(forecast.body) as Map<String, dynamic>;
      final current = payload['current'];
      if (forecast.statusCode != 200 || current is! Map) {
        return _cache[normalized] = null;
      }
      final temperature = double.tryParse('${current['temperature_2m'] ?? ''}');
      final code = int.tryParse('${current['weather_code'] ?? ''}');
      if (temperature == null || code == null) return _cache[normalized] = null;
      return _cache[normalized] = TenantWeather(
        temperature: temperature,
        weatherCode: code,
      );
    } catch (_) {
      return _cache[normalized] = null;
    }
  }
}
