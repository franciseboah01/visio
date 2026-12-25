import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:visio/app/theme.dart';
import 'package:visio/features/auth/models/auth_models.dart';
import 'package:visio/features/auth/presentation/login_screen.dart';
import 'package:visio/features/channels/models/channel_models.dart';
import 'package:visio/features/subscription/models/plan_model.dart';

void main() {
  test('TvChannel & StreamPayload JSON parsing works correctly', () {
    final channel = TvChannel.fromJson({
      'id': 42,
      'display_name': 'RTI 1',
      'logo': 'https://logo.example/rti1.png',
      'category_id': 1,
      'category_name': 'General',
      'country': 'CI',
      'quality': '1080p',
      'is_adult': false,
      'is_favorite': true,
      'health_status': 'online',
      'current_program': {
        'title': 'Journal 20h',
        'starts_at': '2026-12-25T20:00:00Z',
        'ends_at': '2026-12-25T20:45:00Z',
      },
    });

    expect(channel.id, 42);
    expect(channel.displayName, 'RTI 1');
    expect(channel.quality, '1080p');
    expect(channel.isFavorite, isTrue);
    expect(channel.currentProgram?.title, 'Journal 20h');

    final stream = StreamPayload.fromJson({
      'channel_id': 42,
      'display_name': 'RTI 1',
      'stream_url': 'https://example.com/live.m3u8',
      'headers': {
        'User-Agent': 'VisioPlayer/1.0',
        'Referer': 'https://rti.ci/',
      },
    });

    expect(stream.streamUrl, 'https://example.com/live.m3u8');
    expect(stream.headers['User-Agent'], 'VisioPlayer/1.0');
    expect(stream.headers['Referer'], 'https://rti.ci/');
  });

  test('VisioSubscription and PlansPayload parse FCFA plans properly', () {
    final sub = VisioSubscription.fromJson({
      'id': 1,
      'status': 'grace_period',
      'status_label': 'Prolongation',
      'plan_name': 'Mensuel',
      'days_remaining': 2,
      'can_watch': true,
    });

    expect(sub.isGracePeriod, isTrue);
    expect(sub.canWatch, isTrue);

    final plans = PlansPayload.fromJson({
      'currency': 'XOF',
      'trial_days': 3,
      'grace_days': 2,
      'max_devices': 2,
      'payment_instructions': 'Mobile Money',
      'plans': [
        {
          'id': 1,
          'code': 'monthly',
          'name': 'Mensuel',
          'duration_days': 30,
          'price_fcfa': 2500,
          'formatted_price': '2 500 FCFA',
        },
      ],
    });

    expect(plans.currency, 'XOF');
    expect(plans.plans.length, 1);
    expect(plans.plans.first.priceFcfa, 2500);
  });

  testWidgets('LoginScreen renders phone & password fields and validates empty submit',
      (WidgetTester tester) async {
    await tester.pumpWidget(
      ProviderScope(
        child: MaterialApp(
          theme: VisioTheme.darkTheme(),
          home: const LoginScreen(),
        ),
      ),
    );

    expect(find.text('Visio TV'), findsOneWidget);
    expect(find.text('Se connecter'), findsOneWidget);

    await tester.tap(find.text('Se connecter'));
    await tester.pump();

    expect(find.text('Numéro de téléphone invalide'), findsOneWidget);
    expect(find.text('Minimum 6 caractères'), findsOneWidget);
  });
}
