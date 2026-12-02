import '../../core/models/local_mutation_state.dart';

class Budget {
  const Budget({
    required this.id,
    required this.title,
    required this.status,
    required this.total,
    required this.currency,
    this.clientName,
    this.clientId,
    this.prospectName,
    this.prospectId,
    this.clientEmail,
    this.prospectEmail,
    this.validUntil,
    this.description,
    this.footerTerms,
    this.items = const [],
    this.localMutation,
  });

  final int id;
  final String title;
  final String status;
  final double total;
  final String currency;
  final String? clientName;
  final int? clientId;
  final String? prospectName;
  final int? prospectId;
  final String? clientEmail;
  final String? prospectEmail;
  final DateTime? validUntil;
  final String? description;
  final String? footerTerms;
  final List<BudgetLine> items;
  final LocalMutationState? localMutation;

  String? get localOperationId => localMutation?.operationId;
  bool get isPendingSync => localMutation != null;

  String get contactName => (clientName?.trim().isNotEmpty ?? false)
      ? clientName!.trim()
      : (prospectName?.trim().isNotEmpty ?? false)
      ? prospectName!.trim()
      : '';

  String get contactEmail => (clientEmail?.trim().isNotEmpty ?? false)
      ? clientEmail!.trim()
      : (prospectEmail?.trim().isNotEmpty ?? false)
      ? prospectEmail!.trim()
      : '';

  factory Budget.fromJson(Map<String, dynamic> json) {
    final rawItems = json['items'];
    return Budget(
      id: int.tryParse(json['id']?.toString() ?? '') ?? 0,
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString().trim()
          : 'Presupuesto sin título',
      status: json['status']?.toString() ?? 'draft',
      total: double.tryParse(json['total']?.toString() ?? '') ?? 0,
      currency: json['currency']?.toString().trim().isNotEmpty == true
          ? json['currency'].toString().trim()
          : 'EUR',
      clientName: json['client_name']?.toString(),
      clientId: int.tryParse('${json['client_id'] ?? ''}'),
      prospectName: json['prospect_name']?.toString(),
      prospectId: int.tryParse('${json['prospect_id'] ?? ''}'),
      clientEmail: json['client_email']?.toString(),
      prospectEmail: json['prospect_email']?.toString(),
      validUntil: DateTime.tryParse(json['valid_until']?.toString() ?? ''),
      description: json['description']?.toString(),
      footerTerms: json['footer_terms']?.toString(),
      items: rawItems is List
          ? rawItems
                .whereType<Map>()
                .map(
                  (item) =>
                      BudgetLine.fromJson(Map<String, dynamic>.from(item)),
                )
                .toList(growable: false)
          : const [],
    );
  }

  factory Budget.pending({
    required LocalMutationState localMutation,
    required String title,
    required String concept,
    required double unitPrice,
  }) => Budget(
    id: 0,
    title: title,
    status: 'pendiente_sincronizacion',
    total: unitPrice * 1.21,
    currency: 'EUR',
    items: [
      BudgetLine(
        concept: concept,
        qty: 1,
        unitPrice: unitPrice,
        lineTotal: unitPrice * 1.21,
      ),
    ],
    localMutation: localMutation,
  );
}

class BudgetLine {
  const BudgetLine({
    required this.concept,
    required this.qty,
    required this.unitPrice,
    required this.lineTotal,
    this.taxPercent = 0,
    this.discountPercent = 0,
  });

  final String concept;
  final double qty;
  final double unitPrice;
  final double lineTotal;
  final double taxPercent;
  final double discountPercent;

  factory BudgetLine.fromJson(Map<String, dynamic> json) => BudgetLine(
    concept: json['concept']?.toString() ?? 'Linea',
    qty: double.tryParse(json['qty']?.toString() ?? '') ?? 0,
    unitPrice: double.tryParse(json['unit_price']?.toString() ?? '') ?? 0,
    lineTotal: double.tryParse(json['line_total']?.toString() ?? '') ?? 0,
    taxPercent: double.tryParse('${json['tax_percent'] ?? json['tax_rate'] ?? 0}') ?? 0,
    discountPercent: double.tryParse('${json['line_discount_pct'] ?? json['discount_percent'] ?? 0}') ?? 0,
  );
}
