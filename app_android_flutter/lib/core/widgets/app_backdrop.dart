import 'package:flutter/material.dart';

/// Fondo ambiental compartido por todas las rutas de la aplicación.
///
/// Las pantallas siguen definiendo sus superficies operativas con el tema;
/// este widget sólo aporta profundidad al lienzo y no captura interacción.
class AppBackdrop extends StatelessWidget {
  const AppBackdrop({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final baseGradient = isDark
        ? const LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [
              Color(0xFF0A1020),
              Color(0xFF111B31),
              Color(0xFF080D19),
            ],
          )
        : const LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [
              Color(0xFFF7F8F3),
              Color(0xFFEFF4F2),
              Color(0xFFF5F6F0),
            ],
          );
    final ambientGradient = isDark
        ? const RadialGradient(
            center: Alignment(-0.2, -0.45),
            radius: 1.25,
            colors: [Color(0x662A4C78), Color(0x00101C35)],
          )
        : const RadialGradient(
            center: Alignment(-0.2, -0.45),
            radius: 1.25,
            colors: [Color(0x334BA5B8), Color(0x00FFFFFF)],
          );

    return DecoratedBox(
      decoration: BoxDecoration(gradient: baseGradient),
      child: DecoratedBox(
        decoration: BoxDecoration(gradient: ambientGradient),
        child: child,
      ),
    );
  }
}
