import 'dart:async';

import 'package:flutter/material.dart';

import 'app/app.dart';
import 'core/services/mobile_push_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const ForgeNexMobileApp());
  unawaited(MobilePushService.instance.start());
}
