import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/mobile_mutation.dart';
import '../../core/widgets/operation_visuals.dart';
import '../finance/finance_composer.dart';

class Expense {
  const Expense({
    required this.id,
    required this.title,
    required this.category,
    required this.amount,
    required this.currency,
    required this.date,
    this.description,
    this.clientId,
    this.prospectId,
    this.clientName,
    this.prospectName,
    this.lines = const [],
  });

  final int id;
  final String title;
  final String category;
  final double amount;
  final String currency;
  final DateTime? date;
  final String? description;
  final int? clientId;
  final int? prospectId;
  final String? clientName;
  final String? prospectName;
  final List<ExpenseLine> lines;

  factory Expense.fromJson(Map<String, dynamic> json) => Expense(
    id: int.tryParse('${json['id'] ?? 0}') ?? 0,
    title: '${json['title'] ?? 'Gasto'}',
    category: '${json['category'] ?? 'General'}',
    amount: double.tryParse('${json['amount'] ?? 0}') ?? 0,
    currency: '${json['currency'] ?? 'EUR'}',
    date: DateTime.tryParse('${json['expense_date'] ?? ''}'),
    description: json['description']?.toString(),
    clientId: _optionalId(json['client_id']),
    prospectId: _optionalId(json['prospect_id']),
    clientName: json['client_name']?.toString(),
    prospectName: json['prospect_name']?.toString(),
    lines: json['lines'] is List
        ? (json['lines'] as List)
              .whereType<Map>()
              .map((row) => ExpenseLine.fromJson(Map<String, dynamic>.from(row)))
              .toList(growable: false)
        : const [],
  );
}

class ExpenseLine {
  const ExpenseLine({
    required this.title,
    required this.category,
    required this.amount,
    required this.currency,
  });

  final String title;
  final String category;
  final double amount;
  final String currency;

  factory ExpenseLine.fromJson(Map<String, dynamic> json) => ExpenseLine(
    title: '${json['title'] ?? 'Concepto'}',
    category: '${json['category'] ?? 'General'}',
    amount: double.tryParse('${json['amount'] ?? 0}') ?? 0,
    currency: '${json['currency'] ?? 'EUR'}',
  );
}

int? _optionalId(dynamic value) {
  final id = int.tryParse('$value') ?? 0;
  return id > 0 ? id : null;
}

class ExpensesRepository {
  const ExpensesRepository();
  static const _cache = CachedCollectionStore();

  Future<List<Expense>> list(SessionData session) async {
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/expenses?limit=50', method: 'GET');
      final raw = payload['data'] ?? payload['items'];
      final items = raw is List
          ? raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(session, 'expenses', items);
      return items.map(Expense.fromJson).toList(growable: false);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return (await _cache.read(session, 'expenses')).map(Expense.fromJson).toList(growable: false);
    }
  }

  Future<Expense> save(
    SessionData session, {
    Expense? current,
    required String title,
    required String category,
    required double amount,
    required DateTime date,
    String description = '',
    int? clientId,
    int? prospectId,
    List<Map<String, dynamic>>? lines,
  }) async {
    final body = <String, dynamic>{
      'title': title,
      'category': category,
      'amount': amount,
      'expense_date': date.toIso8601String().substring(0, 10),
      'description': description,
      'currency': 'EUR',
      if ((clientId ?? 0) > 0) 'client_id': clientId,
      if ((prospectId ?? 0) > 0) 'prospect_id': prospectId,
      if (lines != null) 'lines': lines,
    };
    final payload = await CrmApi.requestJson(
      session,
      route: current == null ? '/staff/expenses' : '/staff/expenses/${current.id}',
      method: current == null ? 'POST' : 'PUT',
      body: body,
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió el gasto.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Expense.fromJson(Map<String, dynamic>.from(data));
  }

  Future<Expense> detail(SessionData session, int id) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/expenses/$id',
      method: 'GET',
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió el detalle del gasto.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Expense.fromJson(Map<String, dynamic>.from(data));
  }

  Future<void> delete(SessionData session, int id) => CrmApi.requestJson(
    session,
    route: '/staff/expenses/$id',
    method: 'DELETE',
  );
}

class ExpensesTab extends StatefulWidget {
  const ExpensesTab({
    super.key,
    required this.session,
    required this.canCreate,
    required this.canUpdate,
    required this.canDelete,
  });

  final SessionData session;
  final bool canCreate;
  final bool canUpdate;
  final bool canDelete;

  @override
  State<ExpensesTab> createState() => _ExpensesTabState();
}

class _ExpensesTabState extends State<ExpensesTab> {
  final _repository = const ExpensesRepository();
  late Future<List<Expense>> _items = _repository.list(widget.session);
  String _query = '';
  String _categoryFilter = 'all';

  Future<void> _reload() async {
    setState(() => _items = _repository.list(widget.session));
    await _items;
  }

  Future<void> _edit([Expense? expense]) async {
    final result = await showModalBottomSheet<Expense>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _ExpenseComposerSheet(
        session: widget.session,
        repository: _repository,
        current: expense,
      ),
    );
    if (result != null && mounted) _reload();
  }

  Future<void> _open(Expense expense) async {
    final edit = await showModalBottomSheet<Expense>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) {
        Future<Expense>? detailFuture;
        return StatefulBuilder(
          builder: (context, setSheetState) => FutureBuilder<Expense>(
            future: detailFuture ??= _repository.detail(widget.session, expense.id),
            builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const SizedBox(height: 240, child: Center(child: CircularProgressIndicator()));
          }
          if (snapshot.hasError) {
            return Padding(
              padding: const EdgeInsets.all(24),
              child: Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text('No se pudo cargar el gasto.'),
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: () => setSheetState(() => detailFuture = _repository.detail(widget.session, expense.id)),
                      icon: const Icon(Icons.refresh),
                      label: const Text('Reintentar'),
                    ),
                  ],
                ),
              ),
            );
          }
          return _ExpenseDetailSheet(
            expense: snapshot.data ?? expense,
            canEdit: widget.canUpdate,
          );
            },
          ),
        );
      },
    );
    if (edit != null && mounted) _edit(edit);
  }

  Future<void> _delete(Expense item) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Eliminar gasto'),
        content: Text('Eliminar “${item.title}”?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Eliminar'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await _repository.delete(widget.session, item.id);
      if (mounted) _reload();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
      }
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<Expense>>(
    future: _items,
    builder: (context, snapshot) {
      return MobileAsyncView<List<Expense>>(
        snapshot: snapshot,
        onRetry: _reload,
        errorLabel: 'No se pudieron cargar los gastos.',
        builder: (items) {
      final categories = <String>{for (final item in items) item.category}..removeWhere((item) => item.trim().isEmpty);
      final filtered = items.where(_matches).toList(growable: false);
      return Stack(
        children: [
          RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
              children: [
                const OperationSectionHeader(
                  title: 'Gastos',
                  subtitle: 'Registra costes y consulta su impacto en la operación.',
                ),
                TextField(
                  onChanged: (value) => setState(() => _query = value),
                  textInputAction: TextInputAction.search,
                  decoration: InputDecoration(
                    labelText: 'Buscar gastos',
                    prefixIcon: const Icon(Icons.search),
                    suffixIcon: _query.isEmpty ? null : IconButton(onPressed: () => setState(() => _query = ''), icon: const Icon(Icons.clear)),
                  ),
                ),
                if (categories.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        for (final category in ['all', ...categories.toList()]) ...[
                          ChoiceChip(label: Text(category == 'all' ? 'Todos' : category), selected: _categoryFilter == category, onSelected: (_) => setState(() => _categoryFilter = category)),
                          const SizedBox(width: 8),
                        ],
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 10),
                if (filtered.isEmpty)
                  OperationEmptyState(
                    icon: Icons.payments_outlined,
                    title: items.isEmpty ? 'Aún no hay gastos' : 'Sin resultados',
                    detail: items.isEmpty ? 'Registra un gasto para mantener las cuentas al día.' : 'Prueba con otra categoría o búsqueda.',
                  )
                else
                  ...filtered.map((item) => Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Card(
                      child: ListTile(
                        onTap: () => _open(item),
                        minVerticalPadding: 12,
                        leading: Container(
                          width: 42,
                          height: 42,
                          decoration: BoxDecoration(
                            color: AppColors.danger.withOpacity(0.13),
                            borderRadius: BorderRadius.circular(13),
                          ),
                          child: const Icon(
                            Icons.payments_outlined,
                            color: AppColors.danger,
                          ),
                        ),
                        title: Text(item.title),
                        subtitle: Text('${item.category} · ${_dateLabel(item.date)}'),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              '${item.amount.toStringAsFixed(2).replaceAll('.', ',')} ${item.currency}',
                              style: const TextStyle(
                                fontWeight: FontWeight.w800,
                                color: AppColors.danger,
                              ),
                            ),
                            if (widget.canDelete)
                              IconButton(
                                tooltip: 'Eliminar',
                                onPressed: () => _delete(item),
                                icon: const Icon(Icons.delete_outline),
                              ),
                          ],
                        ),
                      ),
                    ),
                  )),
              ],
            ),
          ),
          if (widget.canCreate)
            Positioned(
              right: 16,
              bottom: 16,
              child: FloatingActionButton.extended(
                onPressed: _edit,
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

  bool _matches(Expense expense) {
    final query = _query.trim().toLowerCase();
    final contact = '${expense.clientName ?? ''} ${expense.prospectName ?? ''}';
    final matchesQuery = query.isEmpty || '${expense.title} ${expense.category} $contact'.toLowerCase().contains(query);
    return matchesQuery && (_categoryFilter == 'all' || expense.category == _categoryFilter);
  }
}

class _ExpenseDetailSheet extends StatelessWidget {
  const _ExpenseDetailSheet({required this.expense, required this.canEdit});

  final Expense expense;
  final bool canEdit;

  @override
  Widget build(BuildContext context) {
    final contact = (expense.clientName?.trim().isNotEmpty ?? false)
        ? expense.clientName!
        : (expense.prospectName?.trim().isNotEmpty ?? false)
        ? expense.prospectName!
        : '';
    final lines = expense.lines.isNotEmpty
        ? expense.lines
        : [ExpenseLine(title: expense.title, category: expense.category, amount: expense.amount, currency: expense.currency)];
    final total = lines.fold<double>(0, (sum, line) => sum + line.amount);
    return SafeArea(
      child: FractionallySizedBox(
        heightFactor: 0.78,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(expense.title, style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 8),
              Text('${expense.category} · ${_dateLabel(expense.date)}', style: Theme.of(context).textTheme.bodyMedium),
              if (contact.isNotEmpty) ...[
                const SizedBox(height: 8),
                Chip(avatar: const Icon(Icons.person_outline, size: 16), label: Text(contact)),
              ],
              if ((expense.description ?? '').trim().isNotEmpty) ...[
                const SizedBox(height: 12),
                Text(expense.description!.trim()),
              ],
              const SizedBox(height: 18),
              Text('Líneas', style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 6),
              Expanded(
                child: ListView.separated(
                  itemCount: lines.length,
                  separatorBuilder: (_, __) => const Divider(height: 1),
                  itemBuilder: (_, index) {
                    final line = lines[index];
                    return ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(line.title),
                      subtitle: Text(line.category),
                      trailing: Text('${line.amount.toStringAsFixed(2).replaceAll('.', ',')} ${line.currency}', style: const TextStyle(fontWeight: FontWeight.w800)),
                    );
                  },
                ),
              ),
              const Divider(),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Text('Total', style: TextStyle(fontWeight: FontWeight.w800)),
                  Text('${total.toStringAsFixed(2).replaceAll('.', ',')} ${expense.currency}', style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.danger, fontSize: 18)),
                ],
              ),
              if (canEdit) ...[
                const SizedBox(height: 16),
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => Navigator.pop(context, expense),
                    icon: const Icon(Icons.edit_outlined),
                    label: const Text('Editar gasto'),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _ExpenseComposerSheet extends StatefulWidget {
  const _ExpenseComposerSheet({
    required this.session,
    required this.repository,
    this.current,
  });

  final SessionData session;
  final ExpensesRepository repository;
  final Expense? current;

  @override
  State<_ExpenseComposerSheet> createState() => _ExpenseComposerSheetState();
}

class _ExpenseComposerSheetState extends State<_ExpenseComposerSheet> {
  final _composerRepository = const FinanceComposerRepository();
  final _mutations = MobileMutationRunner();
  final _title = TextEditingController();
  final _amount = TextEditingController();
  final _description = TextEditingController();
  final List<_ExpenseExtraLine> _extraLines = [];
  late Future<FinanceComposerSchema> _schemaFuture;
  FinanceComposerSchema? _schema;
  String? _category;
  int? _clientId;
  int? _prospectId;
  DateTime _date = DateTime.now();
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    final current = widget.current;
    _title.text = current?.title ?? '';
    _amount.text = current?.amount.toStringAsFixed(2) ?? '';
    _description.text = current?.description ?? '';
    _category = current?.category;
    _clientId = current?.clientId;
    _prospectId = current?.prospectId;
    _date = current?.date ?? DateTime.now();
    if (current != null && current.lines.length > 1) {
      _extraLines.addAll(current.lines.skip(1).map((line) => _ExpenseExtraLine(
        title: line.title,
        category: line.category,
        amount: line.amount,
      )));
    }
    _schemaFuture = _loadSchema();
  }

  Future<FinanceComposerSchema> _loadSchema() async {
    final schema = await _composerRepository.load(widget.session, 'expense');
    if (!mounted) return schema;
    setState(() {
      _schema = schema;
      _category ??= '${schema.defaults['category'] ?? 'General'}';
      final defaultDate = DateTime.tryParse('${schema.defaults['expense_date'] ?? ''}');
      if (widget.current == null && defaultDate != null) _date = defaultDate;
    });
    return schema;
  }

  @override
  void dispose() {
    _title.dispose();
    _amount.dispose();
    _description.dispose();
    for (final line in _extraLines) {
      line.dispose();
    }
    _mutations.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
      initialDate: _date,
    );
    if (picked != null && mounted) setState(() => _date = picked);
  }

  Future<void> _save() async {
    final amount = double.tryParse(_amount.text.replaceAll(',', '.'));
    if (_title.text.trim().isEmpty || amount == null || amount <= 0 || _category == null || _extraLines.any((line) => !line.isValid)) return;
    setState(() => _saving = true);
    try {
      final expense = await _mutations.run<Expense>(() => widget.repository.save(
            widget.session,
            current: widget.current,
            title: _title.text.trim(),
            category: _category!,
            amount: amount,
            date: _date,
            description: _description.text.trim(),
            clientId: _clientId,
            prospectId: _prospectId,
            lines: [
              {
                'title': _title.text.trim(),
                'category': _category,
                'amount': amount,
                'currency': 'EUR',
              },
              ..._extraLines.map((line) => line.toJson()),
            ],
          ));
      if (expense == null) return;
      if (mounted) Navigator.pop(context, expense);
    } catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error is CrmApiException ? mobileMutationErrorMessage(error) : '$error')));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: FractionallySizedBox(
      heightFactor: 0.92,
      child: FutureBuilder<FinanceComposerSchema>(
        future: _schemaFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError || _schema == null) {
            return Center(
              child: FilledButton.icon(
                onPressed: () => setState(() => _schemaFuture = _loadSchema()),
                icon: const Icon(Icons.refresh),
                label: const Text('Reintentar'),
              ),
            );
          }
          final schema = _schema!;
          final categories = schema.field('category')?.options ?? const <FinanceOption>[];
          final categoryExists = categories.any((item) => item.value == _category);
          final clientExists = schema.reference('clients').any((item) => item.id == _clientId);
          final prospectExists = schema.reference('prospects').any((item) => item.id == _prospectId);
          final defaultLine = schema.field('lines')?.config['default_item'];
          return Padding(
            padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
            child: Column(
              children: [
                Text(
                  widget.current == null ? schema.title : 'Editar gasto',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 12),
                Expanded(
                  child: ListView(
                    children: [
                      TextField(
                        controller: _title,
                        autofocus: true,
                        decoration: InputDecoration(labelText: schema.field('title')?.label ?? 'Concepto'),
                      ),
                      const SizedBox(height: 12),
                      DropdownButtonFormField<String>(
                        value: categoryExists ? _category : null,
                        decoration: InputDecoration(labelText: schema.field('category')?.label ?? 'Categoría'),
                        items: categories.map((item) => DropdownMenuItem(value: item.value, child: Text(item.label))).toList(growable: false),
                        onChanged: (value) => setState(() => _category = value),
                      ),
                      const SizedBox(height: 12),
                      TextField(
                        controller: _amount,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(labelText: schema.field('amount')?.label ?? 'Importe'),
                      ),
                      const SizedBox(height: 8),
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(schema.field('expense_date')?.label ?? 'Fecha'),
                        subtitle: Text(_dateLabel(_date)),
                        trailing: const Icon(Icons.calendar_today_outlined),
                        onTap: _pickDate,
                      ),
                      DropdownButtonFormField<int?>(
                        value: clientExists ? _clientId : null,
                        decoration: InputDecoration(labelText: schema.field('client_id')?.label ?? 'Cliente (opcional)'),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('Sin cliente')),
                          ...schema.reference('clients').map((item) => DropdownMenuItem<int?>(value: item.id, child: Text(item.label))),
                        ],
                        onChanged: (value) => setState(() { _clientId = value; if (value != null) _prospectId = null; }),
                      ),
                      const SizedBox(height: 12),
                      DropdownButtonFormField<int?>(
                        value: prospectExists ? _prospectId : null,
                        decoration: InputDecoration(labelText: schema.field('prospect_id')?.label ?? 'Prospecto (opcional)'),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('Sin prospecto')),
                          ...schema.reference('prospects').map((item) => DropdownMenuItem<int?>(value: item.id, child: Text(item.label))),
                        ],
                        onChanged: (value) => setState(() { _prospectId = value; if (value != null) _clientId = null; }),
                      ),
                      const SizedBox(height: 12),
                      TextField(
                        controller: _description,
                        maxLines: 3,
                        decoration: InputDecoration(labelText: schema.field('description')?.label ?? 'Notas'),
                      ),
                      const SizedBox(height: 16),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text('Líneas de gasto', style: Theme.of(context).textTheme.titleMedium),
                          if (widget.current == null)
                            TextButton.icon(
                              onPressed: () => setState(() {
                                _extraLines.add(
                                  _ExpenseExtraLine.fromMap(
                                    defaultLine is Map
                                        ? Map<String, dynamic>.from(defaultLine)
                                        : const {},
                                  ),
                                );
                              }),
                              icon: const Icon(Icons.add),
                              label: const Text('Añadir línea'),
                            ),
                        ],
                      ),
                      Text('La primera línea se edita arriba. Cada línea adicional puede tener su propia categoría e importe.', style: Theme.of(context).textTheme.bodySmall),
                      ..._extraLines.asMap().entries.map(
                        (entry) => _ExpenseExtraLineEditor(
                          key: ValueKey(entry.value),
                          line: entry.value,
                          categories: categories,
                          onRemove: () => setState(() {
                            entry.value.dispose();
                            _extraLines.removeAt(entry.key);
                          }),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                MobileSubmitButton(busy: _saving, onPressed: _save, label: schema.submitLabel, busyLabel: 'Guardando...'),
              ],
            ),
          );
        },
      ),
    ),
  );
}

String _dateLabel(DateTime? date) {
  if (date == null) return 'Sin fecha';
  return '${date.day.toString().padLeft(2, '0')}/${date.month.toString().padLeft(2, '0')}/${date.year}';
}

class _ExpenseExtraLine {
  _ExpenseExtraLine({required String title, required String category, required double amount})
      : title = TextEditingController(text: title),
        amount = TextEditingController(text: _expenseNumber(amount)),
        category = category;

  final TextEditingController title;
  final TextEditingController amount;
  String category;

  factory _ExpenseExtraLine.fromMap(Map<String, dynamic> json) => _ExpenseExtraLine(
    title: '${json['title'] ?? ''}',
    category: '${json['category'] ?? 'General'}',
    amount: double.tryParse('${json['amount'] ?? 0}') ?? 0,
  );

  bool get isValid => title.text.trim().isNotEmpty && (double.tryParse(amount.text.replaceAll(',', '.')) ?? 0) > 0;

  Map<String, dynamic> toJson() => {
    'title': title.text.trim(),
    'category': category,
    'amount': double.tryParse(amount.text.replaceAll(',', '.')) ?? 0,
    'currency': 'EUR',
  };

  void dispose() {
    title.dispose();
    amount.dispose();
  }
}

class _ExpenseExtraLineEditor extends StatefulWidget {
  const _ExpenseExtraLineEditor({
    super.key,
    required this.line,
    required this.categories,
    required this.onRemove,
  });

  final _ExpenseExtraLine line;
  final List<FinanceOption> categories;
  final VoidCallback onRemove;

  @override
  State<_ExpenseExtraLineEditor> createState() => _ExpenseExtraLineEditorState();
}

class _ExpenseExtraLineEditorState extends State<_ExpenseExtraLineEditor> {
  @override
  Widget build(BuildContext context) {
    final categoryExists = widget.categories.any((item) => item.value == widget.line.category);
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Row(
              children: [
                Expanded(child: Text('Línea adicional', style: Theme.of(context).textTheme.labelLarge)),
                IconButton(tooltip: 'Eliminar línea', onPressed: widget.onRemove, icon: const Icon(Icons.delete_outline)),
              ],
            ),
            TextField(controller: widget.line.title, decoration: const InputDecoration(labelText: 'Concepto')),
            const SizedBox(height: 8),
            DropdownButtonFormField<String>(
              value: categoryExists ? widget.line.category : null,
              decoration: const InputDecoration(labelText: 'Categoría'),
              items: widget.categories.map((item) => DropdownMenuItem(value: item.value, child: Text(item.label))).toList(growable: false),
              onChanged: (value) {
                if (value != null) setState(() => widget.line.category = value);
              },
            ),
            const SizedBox(height: 8),
            TextField(
              controller: widget.line.amount,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Importe'),
            ),
          ],
        ),
      ),
    );
  }
}

String _expenseNumber(double value) => value == value.roundToDouble() ? value.round().toString() : value.toString();
