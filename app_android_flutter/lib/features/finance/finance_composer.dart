import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';

class FinanceOption {
  const FinanceOption({required this.value, required this.label});

  final String value;
  final String label;

  factory FinanceOption.fromJson(Map<String, dynamic> json) => FinanceOption(
    value: '${json['value'] ?? ''}',
    label: '${json['label'] ?? json['value'] ?? ''}',
  );
}

class FinanceReference {
  const FinanceReference({required this.id, required this.label});

  final int id;
  final String label;

  factory FinanceReference.fromJson(Map<String, dynamic> json) =>
      FinanceReference(
        id: int.tryParse('${json['id'] ?? 0}') ?? 0,
        label: '${json['label'] ?? ''}',
      );
}

class FinanceComposerField {
  const FinanceComposerField({
    required this.key,
    required this.type,
    required this.label,
    required this.required,
    this.options = const [],
    this.config = const {},
  });

  final String key;
  final String type;
  final String label;
  final bool required;
  final List<FinanceOption> options;
  final Map<String, dynamic> config;

  factory FinanceComposerField.fromJson(Map<String, dynamic> json) {
    final rawOptions = json['options'];
    return FinanceComposerField(
      key: '${json['key'] ?? ''}',
      type: '${json['type'] ?? 'text'}',
      label: '${json['label'] ?? json['key'] ?? ''}',
      required: json['required'] == true,
      options: rawOptions is List
          ? rawOptions
                .whereType<Map>()
                .map((item) => FinanceOption.fromJson(
                      Map<String, dynamic>.from(item),
                    ))
                .toList(growable: false)
          : const [],
      config: Map<String, dynamic>.from(json),
    );
  }
}

class FinanceComposerSchema {
  const FinanceComposerSchema({
    required this.documentType,
    required this.title,
    required this.submitLabel,
    required this.defaults,
    required this.fields,
    required this.references,
  });

  final String documentType;
  final String title;
  final String submitLabel;
  final Map<String, dynamic> defaults;
  final List<FinanceComposerField> fields;
  final Map<String, List<FinanceReference>> references;

  FinanceComposerField? field(String key) {
    for (final item in fields) {
      if (item.key == key) return item;
    }
    return null;
  }

  List<FinanceReference> reference(String key) => references[key] ?? const [];

  factory FinanceComposerSchema.fromJson(Map<String, dynamic> json) {
    final rawFields = json['fields'];
    final rawReferences = json['references'];
    final references = <String, List<FinanceReference>>{};
    if (rawReferences is Map) {
      rawReferences.forEach((key, value) {
        if (value is List) {
          references['$key'] = value
              .whereType<Map>()
              .map((item) => FinanceReference.fromJson(
                    Map<String, dynamic>.from(item),
                  ))
              .where((item) => item.id > 0 && item.label.trim().isNotEmpty)
              .toList(growable: false);
        }
      });
    }
    return FinanceComposerSchema(
      documentType: '${json['document_type'] ?? ''}',
      title: '${json['title'] ?? 'Nueva operación'}',
      submitLabel: '${json['submit_label'] ?? 'Guardar'}',
      defaults: json['defaults'] is Map
          ? Map<String, dynamic>.from(json['defaults'] as Map)
          : const {},
      fields: rawFields is List
          ? rawFields
                .whereType<Map>()
                .map((item) => FinanceComposerField.fromJson(
                      Map<String, dynamic>.from(item),
                    ))
                .toList(growable: false)
          : const [],
      references: references,
    );
  }
}

class FinanceComposerRepository {
  const FinanceComposerRepository({
    this.cache = const CachedCollectionStore(),
  });

  final CachedCollectionStore cache;

  Future<FinanceComposerSchema> load(
    SessionData session,
    String documentType,
  ) async {
    final cacheKey = 'finance_composer_$documentType';
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/finance/composer/$documentType',
        method: 'GET',
      );
      final schema = _schema(payload);
      await cache.write(session, cacheKey, [schema]);
      return FinanceComposerSchema.fromJson(schema);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final cached = await cache.read(session, cacheKey);
      if (cached.isEmpty) rethrow;
      return FinanceComposerSchema.fromJson(cached.first);
    }
  }

  Map<String, dynamic> _schema(Map<String, dynamic> payload) {
    final schema = payload['schema'] ?? payload['data'];
    if (schema is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió la configuración del formulario.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Map<String, dynamic>.from(schema);
  }
}
