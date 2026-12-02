class StaffMobileOperation {
  const StaffMobileOperation({required this.id, required this.methods});

  final String id;
  final List<String> methods;

  bool allows(String method) => methods.contains(method.toUpperCase());

  factory StaffMobileOperation.fromJson(Map<String, dynamic> json) =>
      StaffMobileOperation(
        id: json['id']?.toString() ?? '',
        methods: json['methods'] is List
            ? (json['methods'] as List)
                  .map((item) => item.toString().toUpperCase())
                  .toList(growable: false)
            : const [],
      );
}

class StaffMobileColumn {
  const StaffMobileColumn({
    required this.key,
    required this.label,
    required this.type,
  });

  final String key;
  final String label;
  final String type;

  factory StaffMobileColumn.fromJson(Map<String, dynamic> json) =>
      StaffMobileColumn(
        key: json['key']?.toString() ?? '',
        label: json['label']?.toString() ?? '',
        type: json['type']?.toString() ?? 'text',
      );
}

class StaffMobileField {
  const StaffMobileField({
    required this.key,
    required this.label,
    required this.type,
    required this.required,
    required this.options,
  });

  final String key;
  final String label;
  final String type;
  final bool required;
  final List<Map<String, String>> options;

  factory StaffMobileField.fromJson(Map<String, dynamic> json) {
    final rawOptions = json['options'];
    final options = rawOptions is List
        ? rawOptions.whereType<Map>().map((item) {
            final option = Map<String, dynamic>.from(item);
            return <String, String>{
              'value': option['value']?.toString() ?? '',
              'label': option['label']?.toString() ?? '',
            };
          }).toList(growable: false)
        : const <Map<String, String>>[];
    return StaffMobileField(
      key: json['key']?.toString() ?? '',
      label: json['label']?.toString() ?? '',
      type: json['type']?.toString() ?? 'text',
      required: json['required'] == true,
      options: options,
    );
  }
}

class StaffMobileListUi {
  const StaffMobileListUi({
    required this.operation,
    required this.itemId,
    required this.titleField,
    required this.subtitleFields,
    required this.emptyLabel,
    required this.columns,
  });

  final String operation;
  final String itemId;
  final String titleField;
  final List<String> subtitleFields;
  final String emptyLabel;
  final List<StaffMobileColumn> columns;

  factory StaffMobileListUi.fromJson(Map<String, dynamic> json) {
    final rawColumns = json['columns'];
    return StaffMobileListUi(
      operation: json['operation']?.toString() ?? '',
      itemId: json['item_id']?.toString() ?? 'id',
      titleField: json['title_field']?.toString() ?? '',
      subtitleFields: json['subtitle_fields'] is List
          ? (json['subtitle_fields'] as List)
                .map((item) => item.toString())
                .toList(growable: false)
          : const [],
      emptyLabel: json['empty_label']?.toString() ?? 'No hay registros.',
      columns: rawColumns is List
          ? rawColumns
                .whereType<Map>()
                .map((item) => StaffMobileColumn.fromJson(
                      Map<String, dynamic>.from(item),
                    ))
                .where((column) => column.key.isNotEmpty)
                .toList(growable: false)
          : const [],
    );
  }
}

class StaffMobileFormUi {
  const StaffMobileFormUi({
    required this.saveOperation,
    required this.submitLabel,
    required this.fields,
  });

  final String saveOperation;
  final String submitLabel;
  final List<StaffMobileField> fields;

  factory StaffMobileFormUi.fromJson(Map<String, dynamic> json) {
    final rawFields = json['fields'];
    return StaffMobileFormUi(
      saveOperation: json['save_operation']?.toString() ?? '',
      submitLabel: json['submit_label']?.toString() ?? 'Guardar',
      fields: rawFields is List
          ? rawFields
                .whereType<Map>()
                .map((item) => StaffMobileField.fromJson(
                      Map<String, dynamic>.from(item),
                    ))
                .where((field) => field.key.isNotEmpty)
                .toList(growable: false)
          : const [],
    );
  }
}

class StaffMobileModule {
  const StaffMobileModule({
    required this.slug,
    required this.version,
    required this.title,
    required this.icon,
    required this.order,
    required this.screenType,
    required this.capabilities,
    required this.operations,
    required this.listUi,
    required this.formUi,
  });

  final String slug;
  final int version;
  final String title;
  final String icon;
  final int order;
  final String screenType;
  final List<String> capabilities;
  final List<StaffMobileOperation> operations;
  final StaffMobileListUi? listUi;
  final StaffMobileFormUi? formUi;

  bool allows(String operation, String method) {
    return operations.any(
      (item) => item.id == operation && item.allows(method),
    );
  }

  String? methodFor(
    String operation, {
    List<String> preferred = const [],
  }) {
    StaffMobileOperation? match;
    for (final item in operations) {
      if (item.id == operation) {
        match = item;
        break;
      }
    }
    final selected = match;
    if (selected == null) return null;
    for (final method in preferred) {
      if (selected.allows(method)) return method.toUpperCase();
    }
    return selected.methods.isEmpty ? null : selected.methods.first.toUpperCase();
  }

  factory StaffMobileModule.fromJson(Map<String, dynamic> json) =>
      StaffMobileModule(
        slug: json['slug']?.toString() ?? '',
        version: int.tryParse('${json['version'] ?? 1}') ?? 1,
        title: json['title']?.toString() ?? 'Módulo',
        icon: json['icon']?.toString() ?? 'extension',
        order: int.tryParse('${json['order'] ?? 999}') ?? 999,
        screenType: json['screen_type']?.toString() ?? '',
        capabilities: json['capabilities'] is List
            ? (json['capabilities'] as List)
                  .map((item) => item.toString())
                  .toList(growable: false)
            : const [],
        operations: json['operations'] is List
            ? (json['operations'] as List)
                  .whereType<Map>()
                  .map(
                    (item) => StaffMobileOperation.fromJson(
                      Map<String, dynamic>.from(item),
                    ),
                  )
                  .where((operation) => operation.id.isNotEmpty)
                  .toList(growable: false)
            : const [],
        listUi: json['ui'] is Map && (json['ui'] as Map)['list'] is Map
            ? StaffMobileListUi.fromJson(
                Map<String, dynamic>.from((json['ui'] as Map)['list'] as Map),
              )
            : null,
        formUi: json['ui'] is Map && (json['ui'] as Map)['form'] is Map
            ? StaffMobileFormUi.fromJson(
                Map<String, dynamic>.from((json['ui'] as Map)['form'] as Map),
              )
            : null,
      );
}
