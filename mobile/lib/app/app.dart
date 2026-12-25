import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/providers.dart';
import 'router.dart';
import 'theme.dart';

class VisioApp extends ConsumerWidget {
  const VisioApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final router = ref.watch(routerProvider);
    final isTv = ref.watch(platformInfoProvider).valueOrNull?.isTv ?? false;

    return MaterialApp.router(
      title: 'Visio TV',
      debugShowCheckedModeBanner: false,
      theme: VisioTheme.darkTheme(isTv: isTv),
      routerConfig: router,
    );
  }
}
