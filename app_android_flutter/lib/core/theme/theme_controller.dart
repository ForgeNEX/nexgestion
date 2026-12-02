import 'package:flutter/material.dart';

final appThemeMode = ValueNotifier<ThemeMode>(ThemeMode.system);

void toggleAppTheme(Brightness brightness) {
  appThemeMode.value = brightness == Brightness.dark
      ? ThemeMode.light
      : ThemeMode.dark;
}
