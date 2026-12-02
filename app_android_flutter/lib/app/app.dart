import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/theme/theme_controller.dart';
import '../core/services/app_messenger.dart';
import '../core/services/app_update_service.dart';
import '../core/widgets/app_backdrop.dart';
import '../features/bootstrap/bootstrap_gate.dart';

class ForgeNexMobileApp extends StatelessWidget {
  const ForgeNexMobileApp({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<ThemeMode>(
      valueListenable: appThemeMode,
      builder: (context, mode, _) => MaterialApp(
        title: 'NEXGestión',
        debugShowCheckedModeBanner: false,
        scaffoldMessengerKey: appMessengerKey,
        theme: buildAppTheme(),
        darkTheme: buildDarkAppTheme(),
        themeMode: mode,
        home: const BootstrapGate(),
        builder: (context, child) => AppBackdrop(
          child: AppUpdateHost(
            child: child ?? const SizedBox.shrink(),
          ),
        ),
      ),
    );
  }
}
