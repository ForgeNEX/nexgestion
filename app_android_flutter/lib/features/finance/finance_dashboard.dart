import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import '../budgets/budget.dart';
import '../budgets/budgets_repository.dart';
import '../expenses/expenses_tab.dart';
import '../invoices/invoices_tab.dart';

class FinanceDashboard extends StatefulWidget {
  const FinanceDashboard({
    super.key,
    required this.session,
    required this.canReadBudgets,
    required this.canReadInvoices,
    required this.canReadExpenses,
    required this.onOpen,
  });

  final SessionData session;
  final bool canReadBudgets;
  final bool canReadInvoices;
  final bool canReadExpenses;
  final ValueChanged<String> onOpen;

  @override
  State<FinanceDashboard> createState() => _FinanceDashboardState();
}

class _FinanceDashboardState extends State<FinanceDashboard> {
  final _budgets = const BudgetsRepository();
  final _invoices = const InvoicesRepository();
  final _expenses = const ExpensesRepository();
  late Future<_FinanceSummary> _summary = _load();

  Future<List<T>> _optional<T>(bool allowed, Future<List<T>> request) async {
    if (!allowed) return const [];
    try {
      return await request;
    } catch (_) {
      return const [];
    }
  }

  Future<_FinanceSummary> _load() async {
    final data = await Future.wait<Object>([
      _optional(widget.canReadBudgets, _budgets.list(widget.session)),
      _optional(widget.canReadInvoices, _invoices.list(widget.session)),
      _optional(widget.canReadExpenses, _expenses.list(widget.session)),
    ]);
    return _FinanceSummary(
      budgets: data[0] as List<Budget>,
      invoices: data[1] as List<FiscalInvoice>,
      expenses: data[2] as List<Expense>,
    );
  }

  Future<void> _reload() async {
    setState(() => _summary = _load());
    await _summary;
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<_FinanceSummary>(
        future: _summary,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: FilledButton.icon(
                onPressed: _reload,
                icon: const Icon(Icons.refresh),
                label: const Text('Reintentar'),
              ),
            );
          }
          final summary = snapshot.data ?? const _FinanceSummary();
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
              children: [
                const OperationSectionHeader(
                  title: 'Finanzas',
                  subtitle: 'Resumen operativo de presupuestos, facturación y gastos.',
                ),
                LayoutBuilder(
                  builder: (context, constraints) {
                    final columns = constraints.maxWidth >= 900
                        ? 3
                        : constraints.maxWidth >= 560
                            ? 2
                            : 1;
                    return GridView.count(
                      crossAxisCount: columns,
                      crossAxisSpacing: 12,
                      mainAxisSpacing: 12,
                      childAspectRatio: columns == 1
                          ? 2.35
                          : columns == 2
                              ? 1.35
                              : 1.6,
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      children: [
                        if (widget.canReadBudgets)
                          OperationKpiCard(
                            width: double.infinity,
                            label: 'Presupuestos',
                            value: _money(summary.budgetTotal),
                            detail: '${summary.budgets.length} registrados',
                            icon: Icons.request_quote_outlined,
                            color: AppColors.accent,
                            compact: true,
                            onTap: () => widget.onOpen('proposals'),
                          ),
                        if (widget.canReadInvoices)
                          OperationKpiCard(
                            width: double.infinity,
                            label: 'Facturación',
                            value: _money(summary.invoiceTotal),
                            detail: '${summary.invoiceDrafts} borradores',
                            icon: Icons.receipt_long_outlined,
                            color: AppColors.success,
                            compact: true,
                            onTap: () => widget.onOpen('invoices'),
                          ),
                        if (widget.canReadExpenses)
                          OperationKpiCard(
                            width: double.infinity,
                            label: 'Gastos',
                            value: _money(summary.expenseTotal),
                            detail: '${summary.expenses.length} registrados',
                            icon: Icons.account_balance_wallet_outlined,
                            color: AppColors.danger,
                            compact: true,
                            onTap: () => widget.onOpen('expenses'),
                          ),
                      ],
                    );
                  },
                ),
                if (widget.canReadBudgets || widget.canReadInvoices || widget.canReadExpenses) ...[
                  const SizedBox(height: 16),
                  _FinanceMetricsCard(
                    summary: summary,
                    showBudgets: widget.canReadBudgets,
                    showInvoices: widget.canReadInvoices,
                    showExpenses: widget.canReadExpenses,
                  ),
                ],
                const SizedBox(height: 24),
                const SizedBox(height: 8),
                Text(
                  'Accesos rápidos',
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 10),
                if (widget.canReadBudgets)
                  _FinanceAccess(
                    title: 'Presupuestos',
                    description: 'Crea, consulta y envía presupuestos.',
                    icon: Icons.request_quote_outlined,
                    color: AppColors.accent,
                    onTap: () => widget.onOpen('proposals'),
                  ),
                if (widget.canReadInvoices)
                  _FinanceAccess(
                    title: 'Facturas',
                    description: 'Consulta facturas y crea borradores.',
                    icon: Icons.receipt_long_outlined,
                    color: AppColors.success,
                    onTap: () => widget.onOpen('invoices'),
                  ),
                if (widget.canReadExpenses)
                  _FinanceAccess(
                    title: 'Gastos',
                    description: 'Registra, consulta y actualiza gastos.',
                    icon: Icons.account_balance_wallet_outlined,
                    color: AppColors.danger,
                    onTap: () => widget.onOpen('expenses'),
                  ),
              ],
            ),
          );
        },
      );
}

class _FinanceSummary {
  const _FinanceSummary({
    this.budgets = const [],
    this.invoices = const [],
    this.expenses = const [],
  });

  final List<Budget> budgets;
  final List<FiscalInvoice> invoices;
  final List<Expense> expenses;

  double get budgetTotal => budgets.fold(0, (total, item) => total + item.total);
  double get invoiceTotal => invoices.fold(0, (total, item) => total + item.total);
  double get expenseTotal => expenses.fold(0, (total, item) => total + item.amount);
  int get invoiceDrafts => invoices.where((item) => item.status.toLowerCase() == 'draft').length;
}

class _FinanceMetricsCard extends StatelessWidget {
  const _FinanceMetricsCard({
    required this.summary,
    required this.showBudgets,
    required this.showInvoices,
    required this.showExpenses,
  });

  final _FinanceSummary summary;
  final bool showBudgets;
  final bool showInvoices;
  final bool showExpenses;

  @override
  Widget build(BuildContext context) {
    final maxValue = [
      if (showBudgets) summary.budgetTotal,
      if (showInvoices) summary.invoiceTotal,
      if (showExpenses) summary.expenseTotal,
    ].fold(0.0, (max, value) => value > max ? value : max);
    final balance = summary.invoiceTotal - summary.expenseTotal;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Métricas del periodo', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 14),
            if (showBudgets)
              _MetricBar(label: 'Presupuestos', amount: summary.budgetTotal, maxValue: maxValue, color: AppColors.accent),
            if (showInvoices)
              _MetricBar(label: 'Facturación', amount: summary.invoiceTotal, maxValue: maxValue, color: AppColors.success),
            if (showExpenses)
              _MetricBar(label: 'Gastos', amount: summary.expenseTotal, maxValue: maxValue, color: AppColors.danger),
            if (showInvoices && showExpenses) ...[
              const SizedBox(height: 12),
              Text(
                'Balance operativo: ${_money(balance)}',
                style: Theme.of(context).textTheme.titleSmall?.copyWith(
                      color: balance < 0 ? AppColors.danger : AppColors.success,
                      fontWeight: FontWeight.w800,
                    ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _MetricBar extends StatelessWidget {
  const _MetricBar({required this.label, required this.amount, required this.maxValue, required this.color});

  final String label;
  final double amount;
  final double maxValue;
  final Color color;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(label, style: Theme.of(context).textTheme.labelLarge),
                Text(_money(amount), style: Theme.of(context).textTheme.labelLarge),
              ],
            ),
            const SizedBox(height: 6),
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: LinearProgressIndicator(
                value: maxValue == 0 ? 0 : amount / maxValue,
                minHeight: 10,
                color: color,
              ),
            ),
          ],
        ),
      );
}

class _FinanceAccess extends StatelessWidget {
  const _FinanceAccess({required this.title, required this.description, required this.icon, required this.color, required this.onTap});

  final String title;
  final String description;
  final IconData icon;
  final Color color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: OperationActionCard(
          width: double.infinity,
          label: title,
          detail: description,
          icon: icon,
          color: color,
          onTap: onTap,
        ),
      );
}

String _money(double amount) => '${amount.toStringAsFixed(2).replaceAll('.', ',')} EUR';
