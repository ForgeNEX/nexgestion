import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Shared loading/error shell for online mobile screens.
///
/// The caller still owns the Future and the domain-specific empty state. This
/// widget only standardizes transient network states and recovery feedback.
class MobileAsyncView<T> extends StatelessWidget {
  const MobileAsyncView({
    super.key,
    required this.snapshot,
    required this.onRetry,
    required this.builder,
    this.errorLabel = 'No se pudo cargar la información.',
  });

  final AsyncSnapshot<T> snapshot;
  final Future<void> Function() onRetry;
  final Widget Function(T data) builder;
  final String errorLabel;

  @override
  Widget build(BuildContext context) {
    if (snapshot.connectionState == ConnectionState.waiting && !snapshot.hasData) {
      return const Center(child: CircularProgressIndicator());
    }
    if (snapshot.hasError) {
      return _MobileAsyncError(label: errorLabel, onRetry: onRetry);
    }
    final data = snapshot.data;
    if (data == null) {
      return _MobileAsyncError(label: errorLabel, onRetry: onRetry);
    }
    return builder(data);
  }
}

class _MobileAsyncError extends StatelessWidget {
  const _MobileAsyncError({required this.label, required this.onRetry});

  final String label;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(label, textAlign: TextAlign.center),
          const SizedBox(height: 14),
          FilledButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh),
            label: const Text('Reintentar'),
          ),
        ],
      ),
    ),
  );
}

/// Consistent primary mutation CTA with a minimum mobile hit area.
class MobileSubmitButton extends StatelessWidget {
  const MobileSubmitButton({
    super.key,
    required this.busy,
    required this.onPressed,
    required this.label,
    required this.busyLabel,
    this.icon = Icons.save_outlined,
  });

  final bool busy;
  final VoidCallback? onPressed;
  final String label;
  final String busyLabel;
  final IconData icon;

  void _handlePress() {
    if (busy || onPressed == null) return;
    HapticFeedback.lightImpact();
    onPressed!();
  }

  @override
  Widget build(BuildContext context) => SizedBox(
    width: double.infinity,
    height: 52,
    child: FilledButton.icon(
      onPressed: busy ? null : _handlePress,
      icon: busy
          ? const SizedBox(
              width: 18,
              height: 18,
              child: CircularProgressIndicator(strokeWidth: 2),
            )
          : Icon(icon),
      label: Text(busy ? busyLabel : label),
    ),
  );
}
