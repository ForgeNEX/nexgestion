import 'package:flutter/material.dart';
import 'package:flutter_svg/flutter_svg.dart';

String identityInitial(String value) {
  final normalized = value.trim();
  return normalized.isEmpty ? '?' : normalized.substring(0, 1).toUpperCase();
}

bool _isSvgSource(String source) =>
    source.toLowerCase().contains('.svg') ||
    source.toLowerCase().contains('/svg?');

class UserAvatar extends StatelessWidget {
  const UserAvatar({
    super.key,
    required this.name,
    this.imageUrl,
    this.radius = 20,
    this.backgroundColor,
    this.foregroundColor,
  });

  final String name;
  final String? imageUrl;
  final double radius;
  final Color? backgroundColor;
  final Color? foregroundColor;

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    final diameter = radius * 2;
    final innerDiameter = diameter - 4;
    final fallback = Container(
      width: innerDiameter,
      height: innerDiameter,
      color: backgroundColor ?? colorScheme.primaryContainer,
      alignment: Alignment.center,
      child: Text(
        identityInitial(name),
        style: TextStyle(
          color: foregroundColor ?? colorScheme.onPrimaryContainer,
          fontSize: radius * .82,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
    final source = imageUrl?.trim() ?? '';

    return Container(
      width: diameter,
      height: diameter,
      padding: const EdgeInsets.all(2),
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: colorScheme.surface,
        border: Border.all(color: colorScheme.outlineVariant),
      ),
      child: ClipOval(
        child: source.isEmpty
            ? fallback
            : _isSvgSource(source)
            ? SvgPicture.network(
                source,
                width: innerDiameter,
                height: innerDiameter,
                fit: BoxFit.cover,
                placeholderBuilder: (_) => fallback,
                errorBuilder: (_, __, ___) => fallback,
              )
            : Image.network(
                source,
                width: innerDiameter,
                height: innerDiameter,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => fallback,
              ),
      ),
    );
  }
}

class TenantLogo extends StatelessWidget {
  const TenantLogo({
    super.key,
    required this.name,
    this.imageUrl,
    this.size = 44,
  });

  final String name;
  final String? imageUrl;
  final double size;

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    final fallback = Container(
      width: size,
      height: size,
      color: colorScheme.primary.withOpacity(.12),
      alignment: Alignment.center,
      child: Text(
        identityInitial(name),
        style: TextStyle(
          color: colorScheme.primary,
          fontSize: size * .4,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
    final source = imageUrl?.trim() ?? '';

    return SizedBox(
      width: size,
      height: size,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size * .28),
        child: source.isEmpty
            ? fallback
            : _isSvgSource(source)
            ? Container(
                color: Colors.white,
                padding: EdgeInsets.all(size * .12),
                child: SvgPicture.network(
                  source,
                  fit: BoxFit.contain,
                  placeholderBuilder: (_) => fallback,
                  errorBuilder: (_, __, ___) => fallback,
                ),
              )
            : Container(
                color: Colors.white,
                padding: EdgeInsets.all(size * .12),
                child: Image.network(
                  source,
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) => fallback,
                ),
              ),
      ),
    );
  }
}
