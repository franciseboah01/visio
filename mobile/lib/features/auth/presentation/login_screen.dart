import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../app/theme.dart';
import '../../../core/config/api_config.dart';
import '../../../core/providers.dart';
import '../providers/auth_provider.dart';
import 'device_limit_dialog.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _phoneController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscure = true;
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _phoneController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _submit({int? replaceDeviceId}) async {
    if (!(_formKey.currentState?.validate() ?? false)) return;

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final conflict = await ref.read(authProvider.notifier).login(
            phone: _phoneController.text,
            password: _passwordController.text,
            replaceDeviceId: replaceDeviceId,
          );

      if (!mounted) return;

      if (conflict != null) {
        final chosenId = await showDialog<int?>(
          context: context,
          builder: (_) => DeviceLimitDialog(conflict: conflict),
        );
        if (chosenId != null && mounted) {
          await _submit(replaceDeviceId: chosenId);
          return;
        }
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _configureServer() async {
    final storage = ref.read(secureStorageProvider);
    final current = await storage.getCustomApiUrl() ?? ApiConfig.defaultBaseUrl;
    final controller = TextEditingController(text: current);

    if (!mounted) return;
    final saved = await showDialog<String?>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: VisioTheme.surface,
        title: const Text('Adresse du serveur API'),
        content: TextField(
          controller: controller,
          decoration: const InputDecoration(
            labelText: 'URL API (ex. http://192.168.1.10:8000/api/v1)',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Annuler')),
          ElevatedButton(
            onPressed: () => Navigator.pop(ctx, controller.text),
            child: const Text('Enregistrer'),
          ),
        ],
      ),
    );

    if (saved != null) {
      await storage.saveCustomApiUrl(saved);
    }
  }

  @override
  Widget build(BuildContext context) {
    final sessionError = ref.watch(authProvider.select((s) => s.errorMessage));
    final displayedError = _error ?? sessionError;

    return Scaffold(
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(28),
                child: Form(
                  key: _formKey,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Icon(Icons.live_tv_rounded, size: 56, color: VisioTheme.primary),
                      const SizedBox(height: 12),
                      Text(
                        'Visio TV',
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                              fontWeight: FontWeight.bold,
                            ),
                      ),
                      const SizedBox(height: 4),
                      const Text(
                        'Connectez-vous avec votre numéro de téléphone',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: Colors.white70),
                      ),
                      const SizedBox(height: 24),
                      if (displayedError != null) ...[
                        Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: VisioTheme.danger.withValues(alpha: 0.15),
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: VisioTheme.danger),
                          ),
                          child: Text(displayedError, style: const TextStyle(color: Colors.white)),
                        ),
                        const SizedBox(height: 16),
                      ],
                      TextFormField(
                        controller: _phoneController,
                        keyboardType: TextInputType.phone,
                        textInputAction: TextInputAction.next,
                        decoration: const InputDecoration(
                          labelText: 'Numéro de téléphone',
                          hintText: '+2250700000000',
                          prefixIcon: Icon(Icons.phone),
                        ),
                        validator: (v) =>
                            (v == null || v.trim().length < 8) ? 'Numéro de téléphone invalide' : null,
                      ),
                      const SizedBox(height: 16),
                      TextFormField(
                        controller: _passwordController,
                        obscureText: _obscure,
                        textInputAction: TextInputAction.done,
                        onFieldSubmitted: (_) => _submit(),
                        decoration: InputDecoration(
                          labelText: 'Mot de passe',
                          prefixIcon: const Icon(Icons.lock),
                          suffixIcon: IconButton(
                            icon: Icon(_obscure ? Icons.visibility : Icons.visibility_off),
                            onPressed: () => setState(() => _obscure = !_obscure),
                          ),
                        ),
                        validator: (v) =>
                            (v == null || v.length < 6) ? 'Minimum 6 caractères' : null,
                      ),
                      const SizedBox(height: 24),
                      ElevatedButton(
                        onPressed: _loading ? null : () => _submit(),
                        child: _loading
                            ? const SizedBox(
                                height: 20,
                                width: 20,
                                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                              )
                            : const Text('Se connecter'),
                      ),
                      const SizedBox(height: 12),
                      TextButton(
                        onPressed: _loading ? null : () => context.go('/register'),
                        child: const Text("Pas encore de compte ? S'inscrire"),
                      ),
                      Align(
                        alignment: Alignment.center,
                        child: TextButton.icon(
                          onPressed: _configureServer,
                          icon: const Icon(Icons.settings_ethernet, size: 16),
                          label: const Text('Configurer serveur API', style: TextStyle(fontSize: 12)),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
