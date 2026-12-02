class SessionData {
  const SessionData({
    required this.destinationId,
    required this.crmUrl,
    required this.email,
    required this.accessToken,
    this.userId = 0,
    this.displayName,
    this.avatarUrl,
    this.tenantName,
    this.tenantLogoUrl,
    this.capabilities = const <String, dynamic>{},
    this.audience = 'staff',
  });

  final String destinationId;
  final String crmUrl;
  final String email;
  final String accessToken;
  final int userId;
  final String? displayName;
  final String? avatarUrl;
  final String? tenantName;
  final String? tenantLogoUrl;
  final Map<String, dynamic> capabilities;
  final String audience;

  bool get hasCapabilities => capabilities.isNotEmpty;

  bool can(String resource, String action) {
    if (!hasCapabilities) return false;
    final resourceCapabilities = capabilities[resource];
    return resourceCapabilities is Map && resourceCapabilities[action] == true;
  }

  Map<String, dynamic> toJson() {
    return {
      'destinationId': destinationId,
      'crmUrl': crmUrl,
      'email': email,
      'accessToken': accessToken,
      'userId': userId,
      'displayName': displayName,
      'avatarUrl': avatarUrl,
      'tenantName': tenantName,
      'tenantLogoUrl': tenantLogoUrl,
      'capabilities': capabilities,
      'audience': audience,
    };
  }

  factory SessionData.fromJson(Map<String, dynamic> json) {
    final audience = json['audience']?.toString() ?? '';
    if (audience != 'staff' && audience != 'portal') {
      throw const FormatException('Audiencia de sesión no válida.');
    }
    return SessionData(
      destinationId: (json['destinationId'] ?? '').toString(),
      crmUrl: (json['crmUrl'] ?? '').toString(),
      email: (json['email'] ?? '').toString(),
      accessToken: (json['accessToken'] ?? '').toString(),
      userId: int.tryParse('${json['userId'] ?? 0}') ?? 0,
      displayName: json['displayName']?.toString(),
      avatarUrl: json['avatarUrl']?.toString(),
      tenantName: json['tenantName']?.toString(),
      tenantLogoUrl: json['tenantLogoUrl']?.toString(),
      capabilities: json['capabilities'] is Map
          ? Map<String, dynamic>.from(json['capabilities'] as Map)
          : const <String, dynamic>{},
      audience: audience,
    );
  }

  SessionData copyWith({
    String? destinationId,
    String? crmUrl,
    String? email,
    String? accessToken,
    int? userId,
    String? displayName,
    String? avatarUrl,
    String? tenantName,
    String? tenantLogoUrl,
    Map<String, dynamic>? capabilities,
    String? audience,
  }) {
    return SessionData(
      destinationId: destinationId ?? this.destinationId,
      crmUrl: crmUrl ?? this.crmUrl,
      email: email ?? this.email,
      accessToken: accessToken ?? this.accessToken,
      userId: userId ?? this.userId,
      displayName: displayName ?? this.displayName,
      avatarUrl: avatarUrl ?? this.avatarUrl,
      tenantName: tenantName ?? this.tenantName,
      tenantLogoUrl: tenantLogoUrl ?? this.tenantLogoUrl,
      capabilities: capabilities ?? this.capabilities,
      audience: audience ?? this.audience,
    );
  }
}
