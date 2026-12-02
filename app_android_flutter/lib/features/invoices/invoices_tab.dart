import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/mobile_mutation.dart';
import '../../core/widgets/operation_visuals.dart';

double _number(dynamic value) => double.tryParse('${value ?? 0}'.replaceAll(',', '.')) ?? 0;

class FiscalInvoiceLine {
  const FiscalInvoiceLine({
    required this.description,
    required this.quantity,
    required this.unitPrice,
    required this.lineTotal,
  });

  final String description;
  final double quantity;
  final double unitPrice;
  final double lineTotal;

  factory FiscalInvoiceLine.fromJson(Map<String, dynamic> json) => FiscalInvoiceLine(
    description: '${json['description'] ?? json['concept'] ?? 'Línea'}',
    quantity: _number(json['quantity'] ?? json['qty']),
    unitPrice: _number(json['unit_price']),
    lineTotal: _number(json['line_total']),
  );

  Map<String, dynamic> toJson() => {
    'description': description,
    'quantity': quantity,
    'unit_price': unitPrice,
  };
}

class FiscalClient {
  const FiscalClient({required this.id, required this.name, this.taxId = '', this.email = ''});

  final int id;
  final String name;
  final String taxId;
  final String email;

  factory FiscalClient.fromJson(Map<String, dynamic> json) => FiscalClient(
    id: int.tryParse('${json['id'] ?? 0}') ?? 0,
    name: '${json['name'] ?? 'Cliente'}',
    taxId: '${json['dni'] ?? json['tax_id'] ?? ''}',
    email: '${json['email'] ?? ''}',
  );
}

class FiscalInvoice {
  const FiscalInvoice({
    required this.id,
    required this.series,
    required this.number,
    required this.customer,
    required this.description,
    required this.subtotal,
    required this.tax,
    required this.total,
    required this.currency,
    required this.status,
    required this.date,
    this.customerTaxId = '',
    this.clientId,
    this.verifactuStatus = '',
    this.documentType = 'FACTURA',
    this.correctsInvoiceId,
    this.rectificationReasonCode = '',
    this.rectificationReasonDescription = '',
    this.lines = const [],
  });

  final int id;
  final String series;
  final String number;
  final String customer;
  final String customerTaxId;
  final int? clientId;
  final String verifactuStatus;
  final String description;
  final double subtotal;
  final double tax;
  final double total;
  final String currency;
  final String status;
  final DateTime? date;
  final String documentType;
  final int? correctsInvoiceId;
  final String rectificationReasonCode;
  final String rectificationReasonDescription;
  final List<FiscalInvoiceLine> lines;

  bool get isDraft => status.toLowerCase() == 'draft';
  bool get hasFiscalIssue => const {'rejected', 'failed'}.contains(verifactuStatus.toLowerCase());
  bool get isRectification => documentType.toUpperCase() == 'RECTIFICATIVA' || (correctsInvoiceId ?? 0) > 0;
  String get label => series.isEmpty && number.isEmpty ? 'Factura' : '$series-$number';

  factory FiscalInvoice.fromJson(Map<String, dynamic> json) {
    final rawLines = json['lines'];
    return FiscalInvoice(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      series: '${json['series_code'] ?? ''}',
      number: '${json['invoice_number'] ?? ''}',
      customer: '${json['customer_name'] ?? 'Cliente'}',
      customerTaxId: '${json['customer_tax_id'] ?? ''}',
      clientId: int.tryParse('${json['client_id'] ?? ''}'),
      description: '${json['description'] ?? ''}',
      subtotal: _number(json['subtotal_amount']),
      tax: _number(json['tax_amount']),
      total: _number(json['total_amount'] ?? json['total']),
      currency: '${json['currency'] ?? 'EUR'}',
      status: '${json['status'] ?? 'draft'}',
      verifactuStatus: '${json['verifactu_status'] ?? ''}',
      date: DateTime.tryParse('${json['issue_date'] ?? ''}'),
      documentType: '${json['document_type'] ?? json['doc_type'] ?? 'FACTURA'}',
      correctsInvoiceId: int.tryParse('${json['corrects_invoice_id'] ?? ''}'),
      rectificationReasonCode: '${json['rectification_reason_code'] ?? ''}',
      rectificationReasonDescription: '${json['rectification_reason_desc'] ?? ''}',
      lines: rawLines is List
          ? rawLines
                .whereType<Map>()
                .map((line) => FiscalInvoiceLine.fromJson(Map<String, dynamic>.from(line)))
                .toList(growable: false)
          : const [],
    );
  }
}

class InvoicesRepository {
  const InvoicesRepository();
  static const _cache = CachedCollectionStore();

  Future<List<FiscalInvoice>> list(SessionData session) async {
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/fiscal-invoices', method: 'GET');
      final raw = payload['items'] ?? payload['data'];
      final items = raw is List
          ? raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(session, 'invoices', items);
      return items.map(FiscalInvoice.fromJson).toList(growable: false);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return (await _cache.read(session, 'invoices')).map(FiscalInvoice.fromJson).toList(growable: false);
    }
  }

  Future<FiscalInvoice> detail(SessionData session, int invoiceId) async {
    final key = 'invoice_$invoiceId';
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/fiscal-invoices/$invoiceId', method: 'GET');
      final data = payload['data'];
      if (data is! Map) throw const CrmApiException('El CRM no devolvió el detalle de la factura.', kind: CrmApiErrorKind.invalidResponse);
      final row = Map<String, dynamic>.from(data);
      await _cache.write(session, key, [row]);
      return FiscalInvoice.fromJson(row);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final rows = await _cache.read(session, key);
      if (rows.isEmpty) rethrow;
      return FiscalInvoice.fromJson(rows.first);
    }
  }

  Future<List<FiscalClient>> clients(SessionData session, {String query = ''}) async {
    final suffix = query.trim().isEmpty ? '' : '&q=${Uri.encodeQueryComponent(query.trim())}';
    final payload = await CrmApi.requestJson(session, route: '/staff/clients?limit=100$suffix', method: 'GET');
    final raw = payload['items'] ?? payload['data'];
    return raw is List
        ? raw.whereType<Map>().map((row) => FiscalClient.fromJson(Map<String, dynamic>.from(row))).where((client) => client.id > 0).toList(growable: false)
        : const [];
  }

  Future<FiscalInvoice> createRectificationDraft(SessionData session, int invoiceId) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/fiscal-invoices/$invoiceId/rectification-draft',
      method: 'POST',
      body: const {},
    );
    final data = payload['data'];
    final draftId = data is Map ? int.tryParse('${data['id'] ?? 0}') ?? 0 : 0;
    if (draftId <= 0) {
      throw const CrmApiException('El CRM no devolvió la rectificativa.', kind: CrmApiErrorKind.invalidResponse);
    }
    return detail(session, draftId);
  }

  Future<FiscalInvoice> createDraft(
    SessionData session, {
    required String customer,
    required String customerTaxId,
    int? clientId,
    required String concept,
    required List<FiscalInvoiceLine> lines,
    required double taxRate,
    required DateTime date,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/fiscal-invoices',
      method: 'POST',
      body: {
        'customer_name': customer,
        'customer_tax_id': customerTaxId,
        'client_id': clientId ?? 0,
        'description': concept,
        'tax_rate': taxRate,
        'issue_date': date.toIso8601String().substring(0, 10),
        'currency': 'EUR',
        'lines': lines.map((line) => line.toJson()).toList(growable: false),
      },
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException('El CRM no devolvió el borrador.', kind: CrmApiErrorKind.invalidResponse);
    }
    return FiscalInvoice.fromJson(Map<String, dynamic>.from(data));
  }

  Future<FiscalInvoice> updateDraft(
    SessionData session,
    int invoiceId, {
    required String customer,
    required String customerTaxId,
    int? clientId,
    required String concept,
    required List<FiscalInvoiceLine> lines,
    required double taxRate,
    required DateTime date,
    String reasonCode = '',
    String reasonDescription = '',
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/fiscal-invoices/$invoiceId',
      method: 'PUT',
      body: {
        'customer_name': customer,
        'customer_tax_id': customerTaxId,
        'client_id': clientId ?? 0,
        'description': concept,
        'tax_rate': taxRate,
        'issue_date': date.toIso8601String().substring(0, 10),
        'currency': 'EUR',
        'lines': lines.map((line) => line.toJson()).toList(growable: false),
        'rectification_reason_code': reasonCode,
        'rectification_reason_desc': reasonDescription,
      },
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException('El CRM no devolvió el borrador actualizado.', kind: CrmApiErrorKind.invalidResponse);
    }
    return FiscalInvoice.fromJson(Map<String, dynamic>.from(data));
  }
}

class InvoicesTab extends StatefulWidget {
  const InvoicesTab({super.key, required this.session, required this.canCreateDraft});

  final SessionData session;
  final bool canCreateDraft;

  @override
  State<InvoicesTab> createState() => _InvoicesTabState();
}

class _InvoicesTabState extends State<InvoicesTab> {
  final _repository = const InvoicesRepository();
  late Future<List<FiscalInvoice>> _items = _repository.list(widget.session);
  String _query = '';
  String _statusFilter = 'all';

  Future<void> _reload() async {
    setState(() => _items = _repository.list(widget.session));
    await _items;
  }

  Future<void> _create() async {
    final result = await showModalBottomSheet<FiscalInvoice>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => _InvoiceDraftForm(session: widget.session, repository: _repository),
    );
    if (result != null && mounted) {
      await _reload();
    }
  }

  Future<void> _open(FiscalInvoice invoice) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => _InvoiceDetailSheet(session: widget.session, repository: _repository, invoice: invoice, canCreateDraft: widget.canCreateDraft),
    );
    if (mounted) await _reload();
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<FiscalInvoice>>(
    future: _items,
    builder: (context, snapshot) {
      return MobileAsyncView<List<FiscalInvoice>>(
        snapshot: snapshot,
        onRetry: _reload,
        errorLabel: 'No se pudieron cargar las facturas.',
        builder: (items) {
      final filtered = items.where(_matches).toList(growable: false);
      return Stack(
        children: [
          RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 104),
              children: [
                const OperationSectionHeader(
                  title: 'Facturas',
                  subtitle: 'Consulta documentos, borradores y rectificativas.',
                ),
                TextField(
                  onChanged: (value) => setState(() => _query = value),
                  textInputAction: TextInputAction.search,
                  decoration: InputDecoration(
                    labelText: 'Buscar facturas',
                    prefixIcon: const Icon(Icons.search),
                    suffixIcon: _query.isEmpty ? null : IconButton(onPressed: () => setState(() => _query = ''), icon: const Icon(Icons.clear)),
                  ),
                ),
                const SizedBox(height: 10),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      for (final filter in const [
                        MapEntry('all', 'Todas'),
                        MapEntry('draft', 'Borradores'),
                        MapEntry('issued', 'Emitidas'),
                        MapEntry('rectification', 'Rectificativas'),
                        MapEntry('issue', 'Incidencias'),
                      ]) ...[
                        ChoiceChip(label: Text(filter.value), selected: _statusFilter == filter.key, onSelected: (_) => setState(() => _statusFilter = filter.key)),
                        const SizedBox(width: 8),
                      ],
                    ],
                  ),
                ),
                const SizedBox(height: 10),
                if (filtered.isEmpty)
                  OperationEmptyState(
                    icon: Icons.receipt_long_outlined,
                    title: items.isEmpty ? 'Aún no hay facturas' : 'Sin resultados',
                    detail: items.isEmpty ? 'Los nuevos documentos aparecerán aquí.' : 'Prueba con otro filtro o término de búsqueda.',
                  )
                else
                  ...filtered.map((item) {
                    final color = item.hasFiscalIssue ? AppColors.danger : item.isDraft ? AppColors.warning : AppColors.success;
                    return Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: Card(
                        child: ListTile(
                          onTap: () => _open(item),
                          minVerticalPadding: 12,
                          leading: CircleAvatar(backgroundColor: color.withOpacity(.14), child: Icon(Icons.receipt_long_outlined, color: color)),
                          title: Text('${item.label} · ${item.customer}'),
                          subtitle: Text('${_invoiceStatusLabel(item)}${item.description.isEmpty ? '' : ' · ${item.description}'}'),
                          trailing: Text(_money(item.total, item.currency), style: const TextStyle(fontWeight: FontWeight.w800)),
                        ),
                      ),
                    );
                  }),
              ],
            ),
          ),
          if (widget.canCreateDraft)
            Positioned(right: 16, bottom: 16, child: FloatingActionButton.extended(onPressed: _create, icon: const Icon(Icons.add), label: const Text('Borrador'))),
        ],
      );
        },
      );
      },
    );

  bool _matches(FiscalInvoice invoice) {
    final query = _query.trim().toLowerCase();
    final matchesQuery = query.isEmpty || '${invoice.label} ${invoice.customer} ${invoice.description}'.toLowerCase().contains(query);
    if (!matchesQuery) return false;
    return switch (_statusFilter) {
      'draft' => invoice.isDraft,
      'issued' => !invoice.isDraft && !invoice.isRectification && !invoice.hasFiscalIssue,
      'rectification' => invoice.isRectification,
      'issue' => invoice.hasFiscalIssue,
      _ => true,
    };
  }
}

class _InvoiceDetailSheet extends StatefulWidget {
  const _InvoiceDetailSheet({required this.session, required this.repository, required this.invoice, required this.canCreateDraft});

  final SessionData session;
  final InvoicesRepository repository;
  final FiscalInvoice invoice;
  final bool canCreateDraft;

  @override
  State<_InvoiceDetailSheet> createState() => _InvoiceDetailSheetState();
}

class _InvoiceDetailSheetState extends State<_InvoiceDetailSheet> {
  late Future<FiscalInvoice> _detail = widget.repository.detail(widget.session, widget.invoice.id);
  bool _creatingRectification = false;
  bool _editingDraft = false;

  Future<void> _createRectification(FiscalInvoice invoice) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Crear rectificativa'),
        content: const Text('Se creará un borrador R4 por diferencias con los importes inversos de esta factura. La factura original no se modifica.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Crear borrador')),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _creatingRectification = true);
    try {
      await widget.repository.createRectificationDraft(widget.session, invoice.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Borrador rectificativo creado.')));
        Navigator.pop(context);
      }
    } catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    } finally {
      if (mounted) setState(() => _creatingRectification = false);
    }
  }

  Future<void> _editDraft(FiscalInvoice invoice) async {
    setState(() => _editingDraft = true);
    final updated = await showModalBottomSheet<FiscalInvoice>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => _InvoiceDraftForm(
        session: widget.session,
        repository: widget.repository,
        initial: invoice,
      ),
    );
    if (updated != null && mounted) {
      setState(() {
        _editingDraft = false;
        _detail = Future.value(updated);
      });
    } else if (mounted) {
      setState(() => _editingDraft = false);
    }
  }

  @override
  Widget build(BuildContext context) => FractionallySizedBox(
    heightFactor: .86,
    child: FutureBuilder<FiscalInvoice>(
      future: _detail,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError) {
          return Center(child: FilledButton.icon(onPressed: () => setState(() => _detail = widget.repository.detail(widget.session, widget.invoice.id)), icon: const Icon(Icons.refresh), label: const Text('Reintentar')));
        }
        final invoice = snapshot.data ?? widget.invoice;
        return ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 28),
          children: [
            Text(invoice.label, style: Theme.of(context).textTheme.headlineSmall),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                Chip(label: Text(invoice.isRectification ? 'Rectificativa ${invoice.rectificationReasonCode.isEmpty ? 'R4' : invoice.rectificationReasonCode}' : invoice.isDraft ? 'Borrador' : 'Emitida')),
                if (invoice.verifactuStatus.isNotEmpty) Chip(label: Text(_fiscalStatusLabel(invoice.verifactuStatus))),
              ],
            ),
            if (invoice.isDraft && widget.canCreateDraft)
              Padding(
                padding: const EdgeInsets.only(top: 8, bottom: 12),
                child: OutlinedButton.icon(
                  onPressed: _editingDraft ? null : () => _editDraft(invoice),
                  icon: const Icon(Icons.edit_outlined),
                  label: Text(_editingDraft ? 'Abriendo...' : 'Editar borrador'),
                ),
              ),
            if (!invoice.isDraft && !invoice.isRectification && widget.canCreateDraft)
              Padding(
                padding: const EdgeInsets.only(top: 8, bottom: 12),
                child: OutlinedButton.icon(
                  onPressed: _creatingRectification ? null : () => _createRectification(invoice),
                  icon: const Icon(Icons.content_copy_outlined),
                  label: Text(_creatingRectification ? 'Creando...' : 'Crear rectificativa R4'),
                ),
              ),
            const SizedBox(height: 16),
            _DetailField(label: 'Cliente', value: invoice.customer),
            if (invoice.customerTaxId.isNotEmpty) _DetailField(label: 'NIF/CIF', value: invoice.customerTaxId),
            _DetailField(label: 'Concepto', value: invoice.description.isEmpty ? 'Sin descripción' : invoice.description),
            if (invoice.isRectification && invoice.rectificationReasonCode.isNotEmpty)
              _DetailField(
                label: 'Motivo de rectificación',
                value: '${invoice.rectificationReasonCode}${invoice.rectificationReasonDescription.isEmpty ? '' : ' · ${invoice.rectificationReasonDescription}'}',
              ),
            _DetailField(label: 'Fecha', value: _dateLabel(invoice.date)),
            const SizedBox(height: 12),
            Text('Líneas', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 6),
            if (invoice.lines.isEmpty) const Text('Sin líneas detalladas.'),
            for (final line in invoice.lines)
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(line.description),
                subtitle: Text('${line.quantity.toStringAsFixed(2)} × ${_money(line.unitPrice, invoice.currency)}'),
                trailing: Text(_money(line.lineTotal, invoice.currency), style: const TextStyle(fontWeight: FontWeight.w700)),
              ),
            const Divider(height: 28),
            _TotalRow(label: 'Base imponible', value: _money(invoice.subtotal, invoice.currency)),
            _TotalRow(label: 'IVA', value: _money(invoice.tax, invoice.currency)),
            _TotalRow(label: 'Total', value: _money(invoice.total, invoice.currency), emphasized: true),
          ],
        );
      },
    ),
  );
}

class _InvoiceDraftForm extends StatefulWidget {
  const _InvoiceDraftForm({required this.session, required this.repository, this.initial});

  final SessionData session;
  final InvoicesRepository repository;
  final FiscalInvoice? initial;

  @override
  State<_InvoiceDraftForm> createState() => _InvoiceDraftFormState();
}

class _InvoiceDraftFormState extends State<_InvoiceDraftForm> {
  final _customer = TextEditingController();
  final _customerTaxId = TextEditingController();
  final _concept = TextEditingController();
  final _tax = TextEditingController();
  final _reasonDescription = TextEditingController();
  final _mutations = MobileMutationRunner();
  late List<_DraftLine> _lines;
  late DateTime _date;
  late String _reasonCode;
  late Future<List<FiscalClient>> _clients;
  int? _clientId;
  bool _saving = false;

  bool get _isEditing => widget.initial != null;
  bool get _isRectification => widget.initial?.isRectification ?? false;

  double get _subtotal => _lines.fold(0, (sum, line) => sum + line.quantity * line.unitPrice);

  @override
  void initState() {
    super.initState();
    _clients = widget.repository.clients(widget.session);
    final initial = widget.initial;
    if (initial == null) {
      _customer.text = '';
      _customerTaxId.text = '';
      _concept.text = '';
      _tax.text = '21';
      _date = DateTime.now();
      _reasonCode = 'R4';
      _clientId = null;
      _lines = <_DraftLine>[_DraftLine()];
      return;
    }

    _customer.text = initial.customer;
    _customerTaxId.text = initial.customerTaxId;
    _concept.text = initial.description;
    final taxRate = initial.subtotal.abs() < 0.01 ? 21 : initial.tax / initial.subtotal * 100;
    _tax.text = taxRate.toStringAsFixed(2);
    _date = initial.date ?? DateTime.now();
    _clientId = initial.clientId;
    _reasonCode = ['R1', 'R2', 'R3', 'R4', 'R5'].contains(initial.rectificationReasonCode) ? initial.rectificationReasonCode : 'R4';
    _reasonDescription.text = initial.rectificationReasonDescription;
    _lines = initial.lines.isEmpty
        ? <_DraftLine>[_DraftLine()]
        : initial.lines.map((line) => _DraftLine(initial: line)).toList();
  }

  @override
  void dispose() {
    _customer.dispose();
    _customerTaxId.dispose();
    _concept.dispose();
    _tax.dispose();
    _reasonDescription.dispose();
    for (final line in _lines) line.dispose();
    _mutations.dispose();
    super.dispose();
  }

  void _addLine() => setState(() => _lines.add(_DraftLine()));

  void _removeLine(int index) {
    if (_lines.length == 1) return;
    setState(() {
      _lines.removeAt(index).dispose();
    });
  }

  Future<void> _save() async {
    final taxRate = _number(_tax.text);
    final lines = <FiscalInvoiceLine>[];
    for (final line in _lines) {
      final invalidPrice = _isRectification ? line.unitPrice.abs() < 0.0001 : line.unitPrice < 0;
      if (line.description.text.trim().isEmpty || line.quantity <= 0 || invalidPrice) {
        _showError('Completa correctamente todas las líneas.');
        return;
      }
      lines.add(FiscalInvoiceLine(description: line.description.text.trim(), quantity: line.quantity, unitPrice: line.unitPrice, lineTotal: line.quantity * line.unitPrice));
    }
    final validSubtotal = _isRectification ? _subtotal.abs() >= 0.01 : _subtotal > 0;
    if (_customer.text.trim().isEmpty || _concept.text.trim().isEmpty || lines.isEmpty || !validSubtotal || taxRate < 0 || taxRate > 100) {
      _showError('Indica cliente, concepto y al menos una línea con importe.');
      return;
    }
    if (_isRectification && _reasonDescription.text.trim().length > 500) {
      _showError('La descripción del motivo no puede superar 500 caracteres.');
      return;
    }
    setState(() => _saving = true);
    try {
      final invoice = await _mutations.run<FiscalInvoice>(() async => _isEditing
          ? widget.repository.updateDraft(
              widget.session,
              widget.initial!.id,
              customer: _customer.text.trim(),
              customerTaxId: _customerTaxId.text.trim(),
              clientId: _clientId,
              concept: _concept.text.trim(),
              lines: lines,
              taxRate: taxRate,
              date: _date,
              reasonCode: _isRectification ? _reasonCode : '',
              reasonDescription: _isRectification ? _reasonDescription.text.trim() : '',
            )
          : widget.repository.createDraft(widget.session, customer: _customer.text.trim(), customerTaxId: _customerTaxId.text.trim(), clientId: _clientId, concept: _concept.text.trim(), lines: lines, taxRate: taxRate, date: _date));
      if (invoice == null) return;
      if (mounted) Navigator.pop(context, invoice);
    } catch (error) {
      if (mounted) _showError(error is CrmApiException ? mobileMutationErrorMessage(error) : '$error');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _showError(String message) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
    child: SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(_isEditing ? 'Editar borrador de factura' : 'Nuevo borrador de factura', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 8),
          Text(_isRectification
              ? 'Puedes revisar las diferencias y el motivo. El CRM conserva la factura original; la emisión y el envío fiscal se realizan fuera de esta pantalla.'
              : 'El CRM calcula los importes. La emisión y el envío fiscal no se realizan desde esta pantalla.'),
          const SizedBox(height: 16),
          _clientSelector(),
          const SizedBox(height: 12),
          TextField(controller: _customer, autofocus: true, decoration: const InputDecoration(labelText: 'Cliente *')),
          const SizedBox(height: 12),
          TextField(controller: _customerTaxId, decoration: const InputDecoration(labelText: 'NIF/CIF (opcional)')),
          const SizedBox(height: 12),
          TextField(controller: _concept, decoration: const InputDecoration(labelText: 'Concepto general *')),
          const SizedBox(height: 18),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text('Líneas', style: Theme.of(context).textTheme.titleMedium), TextButton.icon(onPressed: _addLine, icon: const Icon(Icons.add), label: const Text('Añadir'))]),
          for (var index = 0; index < _lines.length; index++) _lineEditor(index),
          const SizedBox(height: 8),
          if (_isRectification) ...[
            DropdownButtonFormField<String>(
              value: _reasonCode,
              decoration: const InputDecoration(labelText: 'Motivo para revisión (R1–R5)'),
              items: const [
                DropdownMenuItem(value: 'R1', child: Text('R1 · Error basado en factura')),
                DropdownMenuItem(value: 'R2', child: Text('R2 · Error en datos fiscales')),
                DropdownMenuItem(value: 'R3', child: Text('R3 · Error en tipo impositivo')),
                DropdownMenuItem(value: 'R4', child: Text('R4 · Diferencias')),
                DropdownMenuItem(value: 'R5', child: Text('R5 · Otros motivos')),
              ],
              onChanged: (value) => setState(() => _reasonCode = value ?? 'R4'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _reasonDescription,
              maxLength: 500,
              maxLines: 2,
              decoration: const InputDecoration(labelText: 'Descripción del motivo (opcional)'),
            ),
            const Text('Se conserva en el borrador; la emisión debe validarlo en el CRM.'),
            const SizedBox(height: 6),
          ],
          TextField(controller: _tax, onChanged: (_) => setState(() {}), keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'IVA (%)')),
          ListTile(contentPadding: EdgeInsets.zero, title: const Text('Fecha'), subtitle: Text(_dateLabel(_date)), onTap: () async { final picked = await showDatePicker(context: context, initialDate: _date, firstDate: DateTime(2020), lastDate: DateTime(2100)); if (picked != null) setState(() => _date = picked); }),
          const Divider(),
          _TotalRow(label: 'Base estimada', value: _money(_subtotal, 'EUR')),
          _TotalRow(label: 'Total estimado', value: _money(_subtotal + (_subtotal * _number(_tax.text) / 100), 'EUR'), emphasized: true),
          const SizedBox(height: 12),
          MobileSubmitButton(busy: _saving, onPressed: _save, label: 'Guardar borrador', busyLabel: 'Guardando...'),
        ],
      ),
    ),
  );

  Widget _lineEditor(int index) {
    final line = _lines[index];
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 4, 4, 8),
        child: Column(
          children: [
            Row(children: [Expanded(child: TextField(controller: line.description, onChanged: (_) => setState(() {}), decoration: const InputDecoration(labelText: 'Descripción *'))), IconButton(tooltip: 'Eliminar línea', onPressed: _lines.length == 1 ? null : () => _removeLine(index), icon: const Icon(Icons.close))]),
            Row(children: [Expanded(child: TextField(controller: line.quantityController, onChanged: (_) => setState(() {}), keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Cantidad'))), const SizedBox(width: 12), Expanded(child: TextField(controller: line.unitPriceController, onChanged: (_) => setState(() {}), keyboardType: TextInputType.numberWithOptions(decimal: true, signed: _isRectification), decoration: InputDecoration(labelText: _isRectification ? 'Diferencia unitaria' : 'Precio unitario')))]),
          ],
        ),
      ),
    );
  }

  Widget _clientSelector() => FutureBuilder<List<FiscalClient>>(
    future: _clients,
    builder: (context, snapshot) {
      if (snapshot.hasError) {
        return const Text('No se pudo cargar la agenda del CRM. Puedes continuar con un cliente manual.');
      }
      if (snapshot.connectionState == ConnectionState.waiting) {
        return const InputDecorator(
          decoration: InputDecoration(labelText: 'Cliente del CRM'),
          child: LinearProgressIndicator(minHeight: 2),
        );
      }
      final clients = snapshot.data ?? const <FiscalClient>[];
      final selectedExists = clients.any((client) => client.id == _clientId);
      return DropdownButtonFormField<int?>(
        value: selectedExists ? _clientId : null,
        decoration: const InputDecoration(labelText: 'Cliente del CRM (opcional)'),
        items: [
          const DropdownMenuItem<int?>(value: null, child: Text('Sin vincular')),
          ...clients.map((client) => DropdownMenuItem<int?>(
            value: client.id,
            child: Text(client.taxId.isEmpty ? client.name : '${client.name} · ${client.taxId}'),
          )),
        ],
        onChanged: (value) {
          final matches = clients.where((client) => client.id == value);
          final selected = matches.isEmpty ? null : matches.first;
          setState(() {
            _clientId = value;
            if (selected != null) {
              _customer.text = selected.name;
              if (selected.taxId.isNotEmpty) _customerTaxId.text = selected.taxId;
            }
          });
        },
      );
    },
  );
}

class _DraftLine {
  _DraftLine({FiscalInvoiceLine? initial}) {
    if (initial != null) {
      description.text = initial.description;
      quantityController.text = _decimal(initial.quantity);
      unitPriceController.text = _decimal(initial.unitPrice);
    }
  }

  final description = TextEditingController();
  final quantityController = TextEditingController(text: '1');
  final unitPriceController = TextEditingController();

  double get quantity => _number(quantityController.text);
  double get unitPrice => _number(unitPriceController.text);
  void dispose() { description.dispose(); quantityController.dispose(); unitPriceController.dispose(); }
}

String _decimal(double value) => value.toStringAsFixed(2).replaceFirst(RegExp(r'\.00$'), '');

class _DetailField extends StatelessWidget {
  const _DetailField({required this.label, required this.value});
  final String label;
  final String value;
  @override
  Widget build(BuildContext context) => Padding(padding: const EdgeInsets.only(bottom: 14), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(label, style: Theme.of(context).textTheme.labelMedium), const SizedBox(height: 2), Text(value, style: Theme.of(context).textTheme.titleMedium)]));
}

class _TotalRow extends StatelessWidget {
  const _TotalRow({required this.label, required this.value, this.emphasized = false});
  final String label;
  final String value;
  final bool emphasized;
  @override
  Widget build(BuildContext context) => Padding(padding: const EdgeInsets.symmetric(vertical: 4), child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(label, style: TextStyle(fontWeight: emphasized ? FontWeight.w800 : FontWeight.normal)), Text(value, style: TextStyle(fontWeight: FontWeight.w800, color: emphasized ? AppColors.success : null, fontSize: emphasized ? 18 : null))]));
}

String _money(double value, String currency) => '${value.toStringAsFixed(2).replaceAll('.', ',')} $currency';

String _dateLabel(DateTime? date) => date == null ? 'Sin fecha' : '${date.day.toString().padLeft(2, '0')}/${date.month.toString().padLeft(2, '0')}/${date.year}';

String _invoiceStatusLabel(FiscalInvoice invoice) {
  if (invoice.isDraft) return 'Borrador';
  return invoice.status.toLowerCase() == 'test' ? 'Prueba' : 'Emitida';
}

String _fiscalStatusLabel(String status) => switch (status.toLowerCase()) {
  'draft' => 'Fiscal: pendiente',
  'ready' => 'Fiscal: preparado',
  'queued' || 'sending' => 'Fiscal: enviando',
  'accepted' || 'accepted_with_warnings' => 'Fiscal: aceptada',
  'rejected' || 'failed' => 'Fiscal: requiere revisión',
  _ => 'Fiscal: ${UiText.value('verifactu_status', status)}',
};
