import 'dart:math' as math;

import 'package:flutter/material.dart';

/// Capa decorativa para el acceso: tarjetas operativas que fluyen al fondo.
///
/// No participa en la interacción ni en el árbol semántico. Se mantiene en la
/// propia funcionalidad de autenticación porque no define un fondo global para
/// las superficies operativas de la aplicación.
class LoginProductivityBackground extends StatefulWidget {
  const LoginProductivityBackground({super.key});

  @override
  State<LoginProductivityBackground> createState() =>
      _LoginProductivityBackgroundState();
}

class _LoginProductivityBackgroundState extends State<LoginProductivityBackground>
    with SingleTickerProviderStateMixin, WidgetsBindingObserver {
  late final AnimationController _controller;
  AppLifecycleState _lifecycleState = AppLifecycleState.resumed;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _controller = AnimationController(
      vsync: this,
      duration: const Duration(seconds: 26),
    );
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _syncAnimation();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _lifecycleState = state;
    _syncAnimation();
  }

  void _syncAnimation() {
    final reduceMotion = MediaQuery.maybeOf(context)?.disableAnimations ?? false;
    final canAnimate =
        !reduceMotion && TickerMode.of(context) && _lifecycleState == AppLifecycleState.resumed;
    if (canAnimate) {
      _controller.repeat();
    } else {
      _controller.stop();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return IgnorePointer(
      child: ExcludeSemantics(
        child: RepaintBoundary(
          child: AnimatedBuilder(
            animation: _controller,
            builder: (_, __) => CustomPaint(
              key: const Key('login-productivity-canvas'),
              painter: _ProductivityStackPainter(
                progress: _controller.value,
                isDark: isDark,
              ),
              child: const SizedBox.expand(),
            ),
          ),
        ),
      ),
    );
  }
}

class _ProductivityStackPainter extends CustomPainter {
  const _ProductivityStackPainter({
    required this.progress,
    required this.isDark,
  });

  final double progress;
  final bool isDark;

  static const _cards = <_BackgroundCard>[
    _BackgroundCard(0.14, 0.06, 0.80, -0.16),
    _BackgroundCard(0.82, 0.20, 0.61, 0.13),
    _BackgroundCard(0.33, 0.33, 0.98, -0.08),
    _BackgroundCard(0.70, 0.49, 0.74, 0.18),
    _BackgroundCard(0.08, 0.67, 0.58, -0.11),
    _BackgroundCard(0.55, 0.82, 0.90, 0.09),
    _BackgroundCard(0.91, 0.94, 0.66, -0.15),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    final palette = isDark
        ? const _BackgroundPalette(
            fill: Color(0xFF6EB7DE),
            outline: Color(0xFF96D3F0),
            line: Color(0xFFB4E0F4),
          )
        : const _BackgroundPalette(
            fill: Color(0xFF1E5A85),
            outline: Color(0xFF3F83AC),
            line: Color(0xFF1E5A85),
          );

    for (var index = 0; index < _cards.length; index++) {
      _paintCard(canvas, size, _cards[index], index, palette);
    }
  }

  void _paintCard(
    Canvas canvas,
    Size size,
    _BackgroundCard card,
    int index,
    _BackgroundPalette palette,
  ) {
    final elapsed = (progress + card.phase) % 1.0;
    final verticalProgress = 1.14 - (elapsed * 1.42);
    final depth = 0.68 + (card.scale * 0.30);
    final width = math.min(size.width * 0.42, 180.0) * depth;
    final height = width * 0.62;
    final drift = math.sin((progress * math.pi * 2) + index) * 10;
    final center = Offset(
      (size.width * card.x) + drift,
      size.height * verticalProgress,
    );
    final travelFade = (1 - ((verticalProgress - 0.48).abs() * 1.45)).clamp(0.0, 1.0);
    final opacity = (0.035 + (depth * 0.035)) * travelFade;
    if (opacity <= 0.001) return;

    final rect = Rect.fromCenter(center: Offset.zero, width: width, height: height);
    final cardShape = RRect.fromRectAndRadius(rect, const Radius.circular(20));
    canvas.save();
    canvas.translate(center.dx, center.dy);
    canvas.rotate(card.rotation);
    canvas.drawRRect(cardShape, Paint()..color = palette.fill.withOpacity(opacity));
    canvas.drawRRect(
      cardShape,
      Paint()
        ..color = palette.outline.withOpacity(opacity * 1.9)
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2,
    );

    final linePaint = Paint()
      ..color = palette.line.withOpacity(opacity * 1.7)
      ..strokeWidth = 3
      ..strokeCap = StrokeCap.round;
    final lineStart = -width * 0.30;
    final lineY = -height * 0.16;
    canvas.drawLine(Offset(lineStart, lineY), Offset(width * 0.14, lineY), linePaint);
    canvas.drawLine(
      Offset(lineStart, height * 0.08),
      Offset(width * 0.28, height * 0.08),
      linePaint..color = palette.line.withOpacity(opacity * 0.95),
    );
    canvas.drawCircle(
      Offset(width * 0.29, -height * 0.16),
      4,
      Paint()..color = palette.line.withOpacity(opacity * 1.35),
    );
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _ProductivityStackPainter oldDelegate) =>
      oldDelegate.progress != progress || oldDelegate.isDark != isDark;
}

class _BackgroundCard {
  const _BackgroundCard(this.x, this.phase, this.scale, this.rotation);

  final double x;
  final double phase;
  final double scale;
  final double rotation;
}

class _BackgroundPalette {
  const _BackgroundPalette({
    required this.fill,
    required this.outline,
    required this.line,
  });

  final Color fill;
  final Color outline;
  final Color line;
}
