import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';

Color noteColor(String category, int id) {
  final normalized = category.toLowerCase();
  if (normalized.contains('urgente') || normalized.contains('importante')) {
    return AppColors.danger;
  }
  if (normalized.contains('idea') || normalized.contains('proyecto')) {
    return AppColors.warning;
  }
  const colors = [AppColors.accent, AppColors.success, Color(0xFFBF9DE8)];
  return colors[id.abs() % colors.length];
}

class NoteCategoryPill extends StatelessWidget {
  const NoteCategoryPill({super.key, required this.category});

  final String category;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: AppColors.accent.withOpacity(0.12),
      borderRadius: BorderRadius.circular(99),
    ),
    child: Text(
      category,
      style: Theme.of(context).textTheme.labelSmall?.copyWith(
        color: AppColors.accent,
        fontWeight: FontWeight.w700,
      ),
    ),
  );
}
