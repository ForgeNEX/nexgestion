import 'dart:io';

import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/cached_data_notice.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/mobile_mutation.dart';
import '../../core/widgets/operation_visuals.dart';
import '../finance/finance_composer.dart';
import 'budget.dart';
import 'budgets_repository.dart';

class BudgetsTab extends StatefulWidget {
  const BudgetsTab({super.key, required this.session, required this.canWrite});

  final SessionData session;
  final bool canWrite;

  @override
  State<BudgetsTab> createState() => _BudgetsTabState();
}

class _BudgetsTabState extends State<BudgetsTab> {
  final _repository = const BudgetsRepository();
  late Future<CachedCollectionLoad<Budget>> _budgets =
      _repository.load(widget.session);
  String _query = '';
  String _statusFilter = 'all';

  Future<void> _reload() async {
    setState(() => _budgets = _repository.load(widget.session));
    await _budgets;
  }

  Future<void> _create([Budget? current]) async {
    final created = await showModalBottomSheet<Budget>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) =>
          BudgetCreateSheet(session: widget.session, repository: _repository, initial: current),
    );
    if (created == null || !mounted) return;
    await _reload();
  }

  Future<void> _open(Budget budget) async {
    final result = await showModalBottomSheet<Budget>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) {
        Future<Budget>? detailFuture;
        return StatefulBuilder(
          builder: (context, setSheetState) => FutureBuilder<Budget>(
            future: detailFuture ??= _repository.detail(widget.session, budget.id),
            builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const SizedBox(
              height: 240,
              child: Center(child: CircularProgressIndicator()),
            );
          }
          if (snapshot.hasError) {
            return Padding(
              padding: const EdgeInsets.all(24),
              child: Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text('No se pudo cargar el presupuesto.'),
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: () => setSheetState(() => detailFuture = _repository.detail(widget.session, budget.id)),
                      icon: const Icon(Icons.refresh),
                      label: const Text('Reintentar'),
                    ),
                  ],
                ),
              ),
            );
          }
          return BudgetDetailSheet(
            budget: snapshot.data ?? budget,
            session: widget.session,
            repository: _repository,
            canSend: widget.canWrite,
            canEdit: widget.canWrite && (snapshot.data ?? budget).status.toLowerCase() == 'draft',
          );
            },
          ),
        );
      },
    );
    if (result == null || !mounted) return;
    if (result.status.toLowerCase() == 'draft') {
      await _create(result);
    } else {
      await _reload();
    }
  }

  Future<void> _openLocal(Budget budget) => showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              budget.title,
              style: Theme.of(context).textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 14),
            SelectableText(
              budget.localMutation!.description(),
              style: TextStyle(
                color: budget.localMutation!.requiresReview
                    ? Theme.of(context).colorScheme.error
                    : Theme.of(context).colorScheme.onSurfaceVariant,
              ),
            ),
            const SizedBox(height: 18),
            Text(
              _money(budget.total, budget.currency),
              style: Theme.of(context).textTheme.titleMedium,
            ),
          ],
        ),
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<CachedCollectionLoad<Budget>>(
      future: _budgets,
      builder: (context, snapshot) {
        return MobileAsyncView<CachedCollectionLoad<Budget>>(
          snapshot: snapshot,
          onRetry: _reload,
          errorLabel: 'No se pudieron cargar los presupuestos.',
          builder: (result) {
        final budgets = result.items;
        final filtered = budgets.where(_matches).toList(growable: false);
        return Stack(
          children: [
            RefreshIndicator(
              onRefresh: _reload,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
                children: [
                  const OperationSectionHeader(
                    title: 'Presupuestos',
                    subtitle: 'Prepara propuestas y sigue su estado hasta la aceptación.',
                  ),
                  if (result.isCached)
                    Padding(
                      padding: const EdgeInsets.only(top: 12),
                      child: CachedDataNotice(savedAt: result.savedAt),
                    ),
                  TextField(
                    onChanged: (value) => setState(() => _query = value),
                    textInputAction: TextInputAction.search,
                    decoration: InputDecoration(
                      labelText: 'Buscar presupuestos',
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
                          MapEntry('all', 'Todos'),
                          MapEntry('draft', 'Borradores'),
                          MapEntry('sent', 'Enviados'),
                          MapEntry('accepted', 'Aceptados'),
                          MapEntry('rejected', 'Rechazados'),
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
                      icon: Icons.request_quote_outlined,
                      title: budgets.isEmpty ? 'Aún no hay presupuestos' : 'Sin resultados',
                      detail: budgets.isEmpty ? 'Crea el primero para empezar a trabajar.' : 'Prueba con otro estado o término de búsqueda.',
                    )
                  else
                    ...filtered.map((item) => Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _BudgetCard(
                        budget: item,
                        onTap: item.isPendingSync
                            ? () => _openLocal(item)
                            : () => _open(item),
                      ),
                    )),
                ],
              ),
            ),
            if (widget.canWrite)
              Positioned(
                right: 16,
                bottom: 16,
                child: FloatingActionButton.extended(
                  onPressed: _create,
                  icon: const Icon(Icons.add),
                  label: const Text('Nuevo'),
                ),
              ),
          ],
        );
          },
        );
      },
    );
  }

  bool _matches(Budget budget) {
    final query = _query.trim().toLowerCase();
    final matchesQuery = query.isEmpty || '${budget.title} ${budget.contactName}'.toLowerCase().contains(query);
    if (!matchesQuery) return false;
    final status = budget.status.toLowerCase();
    return _statusFilter == 'all' || status == _statusFilter;
  }
}

class _BudgetCard extends StatelessWidget {
  const _BudgetCard({required this.budget, required this.onTap});

  final Budget budget;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final color = budget.localMutation?.requiresReview == true
        ? AppColors.danger
        : _statusColor(budget.status);
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: color.withOpacity(0.13),
                  borderRadius: BorderRadius.circular(13),
                ),
                child: Icon(Icons.request_quote_outlined, color: color),
              ),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      budget.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 9),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _Pill(
                          label: budget.localMutation?.label ??
                              _statusLabel(budget.status),
                          color: color,
                        ),
                        if (budget.contactName.isNotEmpty)
                          _Pill(
                            label: budget.contactName,
                            color: AppColors.accent,
                            icon: Icons.person_outline,
                          ),
                        if (budget.validUntil != null)
                          _Pill(
                            label: _date(budget.validUntil!),
                            color: AppColors.warning,
                            icon: Icons.event_outlined,
                          ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Text(
                _money(budget.total, budget.currency),
                style: Theme.of(context).textTheme.titleSmall?.copyWith(
                  color: AppColors.success,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class BudgetDetailSheet extends StatelessWidget {
  const BudgetDetailSheet({
    required this.budget,
    required this.session,
    required this.repository,
    required this.canSend,
    required this.canEdit,
  });
  final Budget budget;
  final SessionData session;
  final BudgetsRepository repository;
  final bool canSend;
  final bool canEdit;

  Future<void> _sharePdf(BuildContext context) async {
    try {
      final bytes = await repository.downloadPdf(session, budget.id);
      final directory = await getTemporaryDirectory();
      final file = File('${directory.path}/presupuesto-${budget.id}.pdf');
      await file.writeAsBytes(bytes, flush: true);
      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(file.path)],
          text: budget.title,
          subject: budget.title,
          title: budget.title,
        ),
      );
    } catch (error) {
      if (context.mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _send(BuildContext context) async {
    final emailController = TextEditingController(text: budget.contactEmail);
    final subjectController = TextEditingController(text: 'Presupuesto ${budget.title}'.trim());
    final messageController = TextEditingController();
    final values = await showDialog<Map<String, String>>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(budget.status.toLowerCase() == 'sent' ? 'Reenviar presupuesto' : 'Enviar presupuesto'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: emailController,
                keyboardType: TextInputType.emailAddress,
                decoration: const InputDecoration(labelText: 'Correo del destinatario'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: subjectController,
                decoration: const InputDecoration(labelText: 'Asunto (opcional)'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: messageController,
                maxLines: 4,
                decoration: const InputDecoration(labelText: 'Mensaje (opcional)'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Cancelar')),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, {
              'email': emailController.text.trim(),
              'subject': subjectController.text.trim(),
              'message': messageController.text.trim(),
            }),
            child: Text(budget.status.toLowerCase() == 'sent' ? 'Reenviar' : 'Enviar'),
          ),
        ],
      ),
    );
    emailController.dispose();
    subjectController.dispose();
    messageController.dispose();
    final email = values?['email'] ?? '';
    if (email.isEmpty) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Indica un correo destinatario.')));
      }
      return;
    }
    try {
      final sent = await repository.send(
        session,
        budget.id,
        email,
        subject: values?['subject'] ?? '',
        message: values?['message'] ?? '',
      );
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Presupuesto en cola de envío.')));
        Navigator.pop(context, sent);
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(error.toString()),
            action: SnackBarAction(label: 'Reintentar', onPressed: () => _send(context)),
          ),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: Padding(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(budget.title, style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 10),
          _Pill(
            label: _statusLabel(budget.status),
            color: _statusColor(budget.status),
          ),
          if ((budget.description ?? '').trim().isNotEmpty) ...[
            const SizedBox(height: 16),
            Text(budget.description!.trim()),
          ],
          const SizedBox(height: 18),
          Text('Líneas', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          ...budget.items.map(
            (line) => ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(line.concept),
              subtitle: Text(
                '${line.qty} x ${_money(line.unitPrice, budget.currency)}',
              ),
              trailing: Text(_money(line.lineTotal, budget.currency)),
            ),
          ),
          const Divider(height: 24),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Total',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              Text(
                _money(budget.total, budget.currency),
                style: const TextStyle(
                  color: AppColors.success,
                  fontWeight: FontWeight.w800,
                  fontSize: 18,
                ),
              ),
            ],
          ),
          const SizedBox(height: 20),
          FilledButton.icon(
            onPressed: () => _sharePdf(context),
            icon: const Icon(Icons.ios_share_outlined),
            label: const Text('Compartir PDF'),
          ),
          if (canSend && (budget.status.toLowerCase() == 'draft' || budget.status.toLowerCase() == 'sent')) ...[
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: () => _send(context),
              icon: const Icon(Icons.send_outlined),
              label: Text(budget.status.toLowerCase() == 'sent' ? 'Reenviar presupuesto' : 'Enviar presupuesto'),
            ),
          ],
          if (canEdit) ...[
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: () => Navigator.pop(context, budget),
              icon: const Icon(Icons.edit_outlined),
              label: const Text('Editar presupuesto'),
            ),
          ],
        ],
      ),
    ),
  );
}

class BudgetCreateSheet extends StatefulWidget {
  const BudgetCreateSheet({
    super.key,
    required this.session,
    required this.repository,
    this.clientId,
    this.prospectId,
    this.initial,
  });
  final SessionData session;
  final BudgetsRepository repository;
  final int? clientId;
  final int? prospectId;
  final Budget? initial;

  @override
  State<BudgetCreateSheet> createState() => _BudgetCreateSheetState();
}

class _BudgetCreateSheetState extends State<BudgetCreateSheet> {
  final _composerRepository = const FinanceComposerRepository();
  final _mutations = MobileMutationRunner();
  final _title = TextEditingController();
  final _description = TextEditingController();
  final _terms = TextEditingController();
  late Future<FinanceComposerSchema> _schemaFuture;
  FinanceComposerSchema? _schema;
  final List<_BudgetLineDraft> _items = [];
  int? _clientId;
  int? _prospectId;
  DateTime _validUntil = DateTime.now().add(const Duration(days: 15));
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _clientId = widget.clientId;
    _prospectId = widget.prospectId;
    if (widget.initial != null) {
      _title.text = widget.initial!.title;
      _description.text = widget.initial!.description ?? '';
      _terms.text = widget.initial!.footerTerms ?? '';
      _clientId = widget.initial!.clientId;
      _prospectId = widget.initial!.prospectId;
      _validUntil = widget.initial!.validUntil ?? _validUntil;
    }
    _schemaFuture = _loadSchema();
  }

  Future<FinanceComposerSchema> _loadSchema() async {
    final schema = await _composerRepository.load(widget.session, 'budget');
    if (!mounted) return schema;
    final item = schema.field('items')?.config['default_item'];
    final date = DateTime.tryParse('${schema.defaults['valid_until'] ?? ''}');
    setState(() {
      _schema = schema;
      if (widget.initial == null) {
        _terms.text = '${schema.defaults['footer_terms'] ?? ''}';
        if (date != null) _validUntil = date;
      }
      if (_items.isEmpty) {
        if (widget.initial?.items.isNotEmpty == true) {
          _items.addAll(widget.initial!.items.map(_BudgetLineDraft.fromBudgetLine));
        } else {
          _items.add(_BudgetLineDraft.fromMap(item is Map ? Map<String, dynamic>.from(item) : const {}));
        }
      }
    });
    return schema;
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    _terms.dispose();
    for (final item in _items) { item.dispose(); }
    _mutations.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_title.text.trim().isEmpty || _items.any((item) => !item.isValid)) return;
    setState(() => _saving = true);
    try {
      final budget = await _mutations.run<Budget>(() => widget.initial == null
          ? widget.repository.createDraft(
              widget.session,
              title: _title.text.trim(),
              items: _items.map((item) => item.toJson()).toList(growable: false),
              clientId: _clientId,
              prospectId: _prospectId,
              description: _description.text.trim(),
              footerTerms: _terms.text.trim(),
              validUntil: _validUntil,
            )
          : widget.repository.updateDraft(
              widget.session,
              widget.initial!.id,
              title: _title.text.trim(),
              items: _items.map((item) => item.toJson()).toList(growable: false),
              clientId: _clientId,
              prospectId: _prospectId,
              description: _description.text.trim(),
              footerTerms: _terms.text.trim(),
              validUntil: _validUntil,
            ));
      if (budget == null) return;
      if (mounted) Navigator.of(context).pop(budget);
    } catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error is CrmApiException ? mobileMutationErrorMessage(error) : error.toString())));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(context: context, initialDate: _validUntil, firstDate: DateTime(2020), lastDate: DateTime(2100));
    if (picked != null && mounted) setState(() => _validUntil = picked);
  }

  void _addItem() {
    final raw = _schema?.field('items')?.config['default_item'];
    setState(() => _items.add(_BudgetLineDraft.fromMap(raw is Map ? Map<String, dynamic>.from(raw) : const {})));
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: FractionallySizedBox(
      heightFactor: 0.94,
      child: FutureBuilder<FinanceComposerSchema>(
        future: _schemaFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
          if (snapshot.hasError || _schema == null) return Center(child: FilledButton.icon(onPressed: () => setState(() => _schemaFuture = _loadSchema()), icon: const Icon(Icons.refresh), label: const Text('Reintentar')));
          final schema = _schema!;
          final clientExists = schema.reference('clients').any((item) => item.id == _clientId);
          final prospectExists = schema.reference('prospects').any((item) => item.id == _prospectId);
          final taxRates = (schema.field('items')?.config['tax_rates'] as List? ?? const []).map((item) => double.tryParse('$item') ?? 0).toList(growable: false);
          return Padding(
            padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
            child: Column(children: [
              Text(widget.initial == null ? schema.title : 'Editar presupuesto', style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 12),
              Expanded(child: ListView(children: [
                TextField(controller: _title, autofocus: true, decoration: InputDecoration(labelText: schema.field('title')?.label ?? 'Título')),
                const SizedBox(height: 12),
                DropdownButtonFormField<int?>(value: clientExists ? _clientId : null, decoration: InputDecoration(labelText: schema.field('client_id')?.label ?? 'Cliente (opcional)'), items: [const DropdownMenuItem<int?>(value: null, child: Text('Sin cliente')), ...schema.reference('clients').map((item) => DropdownMenuItem<int?>(value: item.id, child: Text(item.label)))], onChanged: (value) => setState(() { _clientId = value; if (value != null) _prospectId = null; })),
                const SizedBox(height: 12),
                DropdownButtonFormField<int?>(value: prospectExists ? _prospectId : null, decoration: InputDecoration(labelText: schema.field('prospect_id')?.label ?? 'Prospecto (opcional)'), items: [const DropdownMenuItem<int?>(value: null, child: Text('Sin prospecto')), ...schema.reference('prospects').map((item) => DropdownMenuItem<int?>(value: item.id, child: Text(item.label)))], onChanged: (value) => setState(() { _prospectId = value; if (value != null) _clientId = null; })),
                const SizedBox(height: 8),
                ListTile(contentPadding: EdgeInsets.zero, title: Text(schema.field('valid_until')?.label ?? 'Válido hasta'), subtitle: Text(_date(_validUntil)), trailing: const Icon(Icons.calendar_today_outlined), onTap: _pickDate),
                TextField(controller: _description, maxLines: 2, decoration: InputDecoration(labelText: schema.field('description')?.label ?? 'Notas')),
                const SizedBox(height: 16),
                Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(schema.field('items')?.label ?? 'Líneas', style: Theme.of(context).textTheme.titleMedium), TextButton.icon(onPressed: _addItem, icon: const Icon(Icons.add), label: const Text('Añadir línea'))]),
                ..._items.asMap().entries.map((entry) => _BudgetLineEditor(key: ValueKey(entry.value), item: entry.value, taxRates: taxRates, canRemove: _items.length > 1, onRemove: () => setState(() { entry.value.dispose(); _items.removeAt(entry.key); }))),
                const SizedBox(height: 12),
                TextField(controller: _terms, maxLines: 5, decoration: InputDecoration(labelText: schema.field('footer_terms')?.label ?? 'Condiciones')),
              ])),
              const SizedBox(height: 12),
              MobileSubmitButton(busy: _saving, onPressed: _save, label: schema.submitLabel, busyLabel: 'Guardando...'),
            ]),
          );
        },
      ),
    ),
  );
}

class _BudgetLineDraft {
  _BudgetLineDraft({required String concept, required double qty, required double price, required double tax, required double discount})
      : concept = TextEditingController(text: concept), qty = TextEditingController(text: _number(qty)), price = TextEditingController(text: _number(price)), tax = tax, discount = TextEditingController(text: _number(discount));
  final TextEditingController concept;
  final TextEditingController qty;
  final TextEditingController price;
  final TextEditingController discount;
  double tax;
  factory _BudgetLineDraft.fromBudgetLine(BudgetLine line) => _BudgetLineDraft(
    concept: line.concept,
    qty: line.qty,
    price: line.unitPrice,
    tax: line.taxPercent,
    discount: line.discountPercent,
  );
  factory _BudgetLineDraft.fromMap(Map<String, dynamic> json) => _BudgetLineDraft(concept: '${json['concept'] ?? ''}', qty: double.tryParse('${json['qty'] ?? 1}') ?? 1, price: double.tryParse('${json['unit_price'] ?? 0}') ?? 0, tax: double.tryParse('${json['tax_percent'] ?? 0}') ?? 0, discount: double.tryParse('${json['line_discount_pct'] ?? 0}') ?? 0);
  bool get isValid => concept.text.trim().isNotEmpty && (double.tryParse(qty.text.replaceAll(',', '.')) ?? 0) > 0 && (double.tryParse(price.text.replaceAll(',', '.')) ?? -1) >= 0;
  Map<String, dynamic> toJson() => {'concept': concept.text.trim(), 'qty': double.tryParse(qty.text.replaceAll(',', '.')) ?? 0, 'unit_price': double.tryParse(price.text.replaceAll(',', '.')) ?? 0, 'tax_percent': tax, 'line_discount_pct': double.tryParse(discount.text.replaceAll(',', '.')) ?? 0};
  void dispose() { concept.dispose(); qty.dispose(); price.dispose(); discount.dispose(); }
}

class _BudgetLineEditor extends StatelessWidget {
  const _BudgetLineEditor({super.key, required this.item, required this.taxRates, required this.canRemove, required this.onRemove});
  final _BudgetLineDraft item;
  final List<double> taxRates;
  final bool canRemove;
  final VoidCallback onRemove;
  @override Widget build(BuildContext context) => Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(children: [Row(children: [Expanded(child: Text('Línea', style: Theme.of(context).textTheme.labelLarge)), if (canRemove) IconButton(onPressed: onRemove, icon: const Icon(Icons.delete_outline))]), TextField(controller: item.concept, decoration: const InputDecoration(labelText: 'Concepto')), const SizedBox(height: 8), Row(children: [Expanded(child: TextField(controller: item.qty, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Cantidad'))), const SizedBox(width: 10), Expanded(child: TextField(controller: item.price, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Precio sin IVA')))]), const SizedBox(height: 8), Row(children: [Expanded(child: DropdownButtonFormField<double>(value: taxRates.contains(item.tax) ? item.tax : null, decoration: const InputDecoration(labelText: 'IVA'), items: taxRates.map((rate) => DropdownMenuItem(value: rate, child: Text('${_number(rate)} %'))).toList(growable: false), onChanged: (value) { if (value != null) item.tax = value; })), const SizedBox(width: 10), Expanded(child: TextField(controller: item.discount, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Descuento %')))]), ])));
}

String _number(double value) => value == value.roundToDouble() ? value.round().toString() : value.toString();

class _EmptyBudgets extends StatelessWidget {
  const _EmptyBudgets();
  @override
  Widget build(BuildContext context) => const Padding(
    padding: EdgeInsets.only(top: 96),
    child: Center(
      child: Column(
        children: [
          Icon(Icons.request_quote_outlined, size: 44, color: AppColors.accent),
          SizedBox(height: 12),
          Text('No hay presupuestos para mostrar.'),
        ],
      ),
    ),
  );
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label, required this.color, this.icon});
  final String label;
  final Color color;
  final IconData? icon;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
    decoration: BoxDecoration(
      color: color.withOpacity(0.12),
      borderRadius: BorderRadius.circular(99),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (icon != null) ...[
          Icon(icon, size: 13, color: color),
          const SizedBox(width: 5),
        ],
        Text(
          label,
          overflow: TextOverflow.ellipsis,
          style: Theme.of(context).textTheme.labelMedium?.copyWith(
            color: color,
            fontWeight: FontWeight.w700,
          ),
        ),
      ],
    ),
  );
}

Color _statusColor(String status) {
  final value = status.toLowerCase();
  if (value.contains('pendiente_sincronizacion')) return AppColors.warning;
  if (value.contains('accept') || value.contains('aprob'))
    return AppColors.success;
  if (value.contains('reject') ||
      value.contains('cancel') ||
      value.contains('expir'))
    return AppColors.danger;
  if (value.contains('send') || value.contains('envi'))
    return AppColors.warning;
  return AppColors.accent;
}

String _statusLabel(String status) {
  if (status.toLowerCase() == 'pendiente_sincronizacion')
    return 'Pendiente de envío';
  return switch (status.toLowerCase()) {
    'draft' => 'Borrador',
    'sent' => 'Enviado',
    'accepted' => 'Aceptado',
    'rejected' => 'Rechazado',
    'cancelled' => 'Cancelado',
    'converted' => 'Convertido',
    _ => status.trim().isEmpty ? 'Borrador' : UiText.value('status', status),
  };
}

String _money(double value, String currency) =>
    '${value.toStringAsFixed(2).replaceAll('.', ',')} $currency';
String _date(DateTime date) =>
    '${date.day.toString().padLeft(2, '0')}/${date.month.toString().padLeft(2, '0')}/${date.year}';
