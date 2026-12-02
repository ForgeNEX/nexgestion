import 'package:flutter/material.dart';

class OperationAnimatedEntry extends StatelessWidget {
  const OperationAnimatedEntry({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    if (MediaQuery.maybeOf(context)?.disableAnimations == true) return child;

    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: const Duration(milliseconds: 320),
      curve: Curves.easeOutCubic,
      builder: (context, value, child) => Opacity(
        opacity: value,
        child: Transform.translate(
          offset: Offset(0, (1 - value) * 8),
          child: child,
        ),
      ),
      child: child,
    );
  }
}

class OperationKpiCard extends StatelessWidget {
  const OperationKpiCard({
    super.key,
    required this.width,
    required this.label,
    required this.value,
    required this.icon,
    required this.color,
    required this.onTap,
    this.detail,
    this.progress,
    this.compact = false,
  });

  final double width;
  final String label;
  final String value;
  final IconData icon;
  final Color color;
  final VoidCallback onTap;
  final String? detail;
  final double? progress;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colorScheme = theme.colorScheme;
    final detailText = detail?.trim();
    final iconSize = compact ? 34.0 : 38.0;
    final contentPadding = compact ? 14.0 : 16.0;
    final valueStyle = compact
        ? theme.textTheme.headlineMedium
        : theme.textTheme.displaySmall;
    final cardColor = Color.alphaBlend(
      color.withOpacity(theme.brightness == Brightness.dark ? .13 : .07),
      colorScheme.surface,
    );
    return Semantics(
      button: true,
      label: '$label: $value${detailText?.isNotEmpty == true ? '. $detailText' : ''}',
      child: OperationAnimatedEntry(
        child: SizedBox(
          width: width,
          child: Card(
            color: cardColor,
            elevation: theme.brightness == Brightness.dark ? 1 : 2,
            shadowColor: color.withOpacity(.12),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onTap,
              borderRadius: BorderRadius.circular(22),
              child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: EdgeInsets.fromLTRB(
                    contentPadding,
                    contentPadding,
                    contentPadding,
                    compact ? 12 : 15,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Container(
                            width: iconSize,
                            height: iconSize,
                            decoration: BoxDecoration(
                              color: color.withOpacity(.16),
                              borderRadius: BorderRadius.circular(13),
                            ),
                            child: Icon(icon, color: color, size: 21),
                          ),
                          const Spacer(),
                          Icon(
                            Icons.arrow_forward_rounded,
                            size: 17,
                            color: colorScheme.onSurfaceVariant,
                          ),
                        ],
                      ),
                      SizedBox(height: compact ? 11 : 16),
                      Text(
                        value,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: valueStyle?.copyWith(
                          color: color,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.7,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        label,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.labelMedium?.copyWith(
                          color: colorScheme.onSurfaceVariant,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.15,
                          height: 1.2,
                        ),
                      ),
                      if (detailText?.isNotEmpty == true) ...[
                        const SizedBox(height: 6),
                        Text(
                          detailText!,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color: colorScheme.onSurfaceVariant,
                            height: 1.25,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                if (progress != null)
                  Padding(
                    padding: EdgeInsets.fromLTRB(
                      contentPadding,
                      0,
                      contentPadding,
                      compact ? 12 : 15,
                    ),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(99),
                      child: LinearProgressIndicator(
                        value: progress!.clamp(0.0, 1.0).toDouble(),
                        minHeight: 5,
                        color: color,
                        backgroundColor: color.withOpacity(0.10),
                      ),
                    ),
                  ),
                if (progress == null)
                  Padding(
                    padding: EdgeInsets.fromLTRB(
                      contentPadding,
                      0,
                      contentPadding,
                      compact ? 12 : 15,
                    ),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(99),
                      child: Container(
                        height: 5,
                        color: color.withOpacity(0.13),
                      ),
                    ),
                  ),
              ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class OperationSectionHeader extends StatelessWidget {
  const OperationSectionHeader({
    super.key,
    required this.title,
    required this.subtitle,
    this.action,
  });

  final String title;
  final String subtitle;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 16),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.4,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                subtitle,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ),
        ),
        if (action != null) ...[
          const SizedBox(width: 12),
          action!,
        ],
      ],
    ),
  );
}

class OperationEmptyState extends StatelessWidget {
  const OperationEmptyState({
    super.key,
    required this.icon,
    required this.title,
    required this.detail,
  });

  final IconData icon;
  final String title;
  final String detail;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(24, 64, 24, 40),
    child: Column(
      children: [
        Container(
          width: 58,
          height: 58,
          decoration: BoxDecoration(
            color: Theme.of(context).colorScheme.primary.withOpacity(0.10),
            borderRadius: BorderRadius.circular(18),
          ),
          child: Icon(
            icon,
            color: Theme.of(context).colorScheme.primary,
            size: 28,
          ),
        ),
        const SizedBox(height: 16),
        Text(
          title,
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 6),
        Text(
          detail,
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.bodyMedium?.copyWith(
            color: Theme.of(context).colorScheme.onSurfaceVariant,
          ),
        ),
      ],
    ),
  );
}

class OperationChartDatum {
  const OperationChartDatum({
    required this.label,
    required this.value,
    required this.color,
  });

  final String label;
  final int value;
  final Color color;
}

class OperationBarChart extends StatelessWidget {
  const OperationBarChart({
    super.key,
    required this.data,
    required this.semanticLabel,
  });

  final List<OperationChartDatum> data;
  final String semanticLabel;

  @override
  Widget build(BuildContext context) {
    final maxValue = data.fold<int>(
      1,
      (max, item) => item.value > max ? item.value : max,
    );
    return Semantics(
      container: true,
      label: semanticLabel,
      child: SizedBox(
        height: 154,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: data
              .map(
                (item) => Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 5),
                    child: Column(
                      children: [
                        Text(
                          '${item.value}',
                          style: Theme.of(context).textTheme.labelLarge?.copyWith(
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        const SizedBox(height: 7),
                        Expanded(
                          child: Align(
                            alignment: Alignment.bottomCenter,
                            child: FractionallySizedBox(
                              widthFactor: 0.62,
                              heightFactor: item.value / maxValue,
                              child: DecoratedBox(
                                decoration: BoxDecoration(
                                  color: item.color,
                                  borderRadius: BorderRadius.circular(10),
                                ),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          item.label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color: Theme.of(context).colorScheme.onSurfaceVariant,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              )
              .toList(growable: false),
        ),
      ),
    );
  }
}

class OperationActionCard extends StatelessWidget {
  const OperationActionCard({
    super.key,
    required this.width,
    required this.label,
    required this.detail,
    required this.icon,
    required this.color,
    required this.onTap,
  });

  final double width;
  final String label;
  final String detail;
  final IconData icon;
  final Color color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colorScheme = theme.colorScheme;
    final cardColor = Color.alphaBlend(
      color.withOpacity(theme.brightness == Brightness.dark ? .11 : .06),
      colorScheme.surface,
    );
    return Semantics(
      button: true,
      label: '$label. $detail',
      child: OperationAnimatedEntry(
        child: SizedBox(
          width: width,
          child: Card(
            color: cardColor,
            elevation: theme.brightness == Brightness.dark ? 0 : 2,
            shadowColor: color.withOpacity(.10),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onTap,
              borderRadius: BorderRadius.circular(22),
              child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: color.withOpacity(.15),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Icon(icon, color: color, size: 20),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.labelLarge?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        detail,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          color: Theme.of(context).colorScheme.onSurfaceVariant,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 4),
                Icon(
                  Icons.arrow_forward_rounded,
                  size: 16,
                  color: colorScheme.onSurfaceVariant,
                ),
              ],
              ),
            ),
          ),
        ),
      ),
    ),
  );
  }
}
