import 'package:flutter/material.dart';

abstract final class AppColors {
  static const brandNavy = Color(0xFF04132D);
  static const brandRed = Color(0xFFB43831);
  static const background = Color(0xFFF5F6F0);
  static const surface = Color(0xFFFFFFFF);
  static const surfaceRaised = Color(0xFFFBFCF8);
  static const outline = Color(0xFFE1E7E3);
  static const ink = Color(0xFF17212B);
  static const primary = Color(0xFF2B6682);
  static const accent = Color(0xFF72B7D3);
  static const accentStrong = Color(0xFF04132D);
  static const success = Color(0xFF4CA878);
  static const warning = Color(0xFFC58B27);
  static const coral = Color(0xFFE89467);
  static const lavender = Color(0xFF9B82D8);
  static const danger = brandRed;
}

ThemeData buildAppTheme() {
  return _buildTheme(Brightness.light);
}

ThemeData buildDarkAppTheme() {
  return _buildTheme(Brightness.dark);
}

ThemeData _buildTheme(Brightness brightness) {
  final isDark = brightness == Brightness.dark;
  final surface = isDark ? const Color(0xFF111B2E) : AppColors.surface;
  final surfaceRaised = isDark
      ? const Color(0xFF19243A)
      : AppColors.surfaceRaised;
  final outline = isDark ? const Color(0xFF2B3A54) : AppColors.outline;
  const scheme = ColorScheme.light(
    primary: AppColors.primary,
    onPrimary: Colors.white,
    secondary: AppColors.success,
    onSecondary: Colors.white,
    surface: AppColors.surface,
    onSurface: AppColors.ink,
    onSurfaceVariant: Color(0xFF617083),
    outline: AppColors.outline,
    outlineVariant: AppColors.outline,
    error: AppColors.danger,
  );
  final colorScheme = isDark
      ? const ColorScheme.dark(
          primary: Color(0xFF8FC7E4),
          onPrimary: Color(0xFF06212C),
          secondary: Color(0xFF75C99B),
          onSecondary: Color(0xFF06291A),
          surface: Color(0xFF111B2E),
          onSurface: Color(0xFFF4F7FC),
          onSurfaceVariant: Color(0xFFB9C4D5),
          outline: Color(0xFF2B3A54),
          outlineVariant: Color(0xFF233148),
          error: Color(0xFFFFB4AB),
        )
      : scheme;

  final outlinedBorder = OutlineInputBorder(
    borderRadius: BorderRadius.circular(16),
    borderSide: BorderSide(color: outline),
  );

  return ThemeData(
    useMaterial3: true,
    fontFamily: 'Roboto',
    colorScheme: colorScheme,
    scaffoldBackgroundColor: Colors.transparent,
    appBarTheme: AppBarTheme(
      backgroundColor: Colors.transparent,
      surfaceTintColor: Colors.transparent,
      foregroundColor: colorScheme.onSurface,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      toolbarHeight: 64,
      titleTextStyle: TextStyle(
        color: colorScheme.onSurface,
        fontSize: 21,
        height: 1.2,
        fontWeight: FontWeight.w700,
      ),
    ),
    cardTheme: CardThemeData(
      color: isDark ? surface.withOpacity(0.94) : surface,
      margin: EdgeInsets.zero,
      elevation: isDark ? 2 : 1,
      shadowColor: Colors.black.withOpacity(isDark ? 0.24 : 0.08),
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(22),
        side: BorderSide(
          color: isDark ? outline : Colors.transparent,
          width: isDark ? 1 : 0,
        ),
      ),
    ),
    drawerTheme: DrawerThemeData(
      backgroundColor: surface,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.horizontal(right: Radius.circular(24)),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: surface,
      surfaceTintColor: Colors.transparent,
      height: 80,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
      indicatorColor: colorScheme.primary.withOpacity(0.12),
      indicatorShape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
      ),
      iconTheme: WidgetStateProperty.resolveWith(
        (states) => IconThemeData(
          size: 24,
          color: states.contains(WidgetState.selected)
              ? colorScheme.primary
              : colorScheme.onSurfaceVariant,
        ),
      ),
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          color: states.contains(WidgetState.selected)
              ? colorScheme.primary
              : colorScheme.onSurfaceVariant,
          fontWeight: states.contains(WidgetState.selected)
              ? FontWeight.w700
              : FontWeight.w500,
        ),
      ),
    ),
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(
        minimumSize: const Size.square(48),
        padding: const EdgeInsets.all(12),
        tapTargetSize: MaterialTapTargetSize.padded,
      ),
    ),
    floatingActionButtonTheme: const FloatingActionButtonThemeData(
      backgroundColor: AppColors.primary,
      foregroundColor: Colors.white,
      extendedTextStyle: TextStyle(fontWeight: FontWeight.w700),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size(0, 52),
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
        shape: const StadiumBorder(),
        textStyle: const TextStyle(fontWeight: FontWeight.w700),
      ),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: surfaceRaised,
      selectedColor: colorScheme.primary.withOpacity(0.12),
      side: BorderSide(color: outline.withOpacity(isDark ? 1 : .7)),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      labelStyle: TextStyle(
        color: colorScheme.onSurface,
        fontWeight: FontWeight.w600,
      ),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: surfaceRaised,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      suffixIconConstraints: const BoxConstraints(
        minWidth: 48,
        minHeight: 48,
      ),
      border: outlinedBorder,
      enabledBorder: outlinedBorder,
      focusedBorder: outlinedBorder.copyWith(
        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
      ),
    ),
    dividerTheme: DividerThemeData(color: outline),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: surfaceRaised,
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ),
  );
}
