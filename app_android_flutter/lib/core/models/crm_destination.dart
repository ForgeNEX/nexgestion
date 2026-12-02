enum CrmAudience {
  staff,
  portal;

  String get storageValue => name;

  String get label => this == CrmAudience.staff ? 'Equipo' : 'Portal cliente';
}

class CrmDestination {
  const CrmDestination({
    required this.id,
    required this.crmUrl,
    required this.label,
    this.audience = CrmAudience.staff,
  });

  final String id;
  final String crmUrl;
  final String label;
  final CrmAudience audience;

  Map<String, dynamic> toJson() => {
    'id': id,
    'crmUrl': crmUrl,
    'label': label,
    'audience': audience.storageValue,
  };

  factory CrmDestination.fromJson(Map<String, dynamic> json) {
    final audience = json['audience']?.toString();
    return CrmDestination(
      id: (json['id'] ?? '').toString(),
      crmUrl: (json['crmUrl'] ?? '').toString(),
      label: (json['label'] ?? '').toString(),
      audience: audience == CrmAudience.portal.storageValue
          ? CrmAudience.portal
          : CrmAudience.staff,
    );
  }
}
