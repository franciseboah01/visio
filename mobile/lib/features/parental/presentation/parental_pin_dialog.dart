import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../auth/providers/auth_provider.dart';

class ParentalPinDialog extends ConsumerStatefulWidget {
  const ParentalPinDialog({super.key, this.isSetup = false});

  final bool isSetup;

  @override
  ConsumerState<ParentalPinDialog> createState() => _ParentalPinDialogState();
}

class _ParentalPinDialogState extends ConsumerState<ParentalPinDialog> {
  final _currentPinController = TextEditingController();
  final _pinController = TextEditingController();
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _currentPinController.dispose();
    _pinController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final pin = _pinController.text.trim();
    if (!RegExp(r'^[0-9]{4}$').hasMatch(pin)) {
      setState(() => _error = 'Le code PIN doit contenir exactement 4 chiffres.');
      return;
    }

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      if (widget.isSetup) {
        await ref.read(authProvider.notifier).setParentalPin(
              pin: pin,
              currentPin: _currentPinController.text.trim(),
              enabled: true,
            );
        if (mounted) Navigator.of(context).pop(true);
      } else {
        final ok = await ref.read(authProvider.notifier).verifyParentalPin(pin);
        if (!mounted) return;
        if (ok) {
          Navigator.of(context).pop(true);
        } else {
          setState(() => _error = 'Code PIN incorrect.');
        }
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final hasPin = ref.watch(authProvider.select((s) => s.user?.hasParentalPin ?? false));

    return AlertDialog(
      backgroundColor: VisioTheme.surface,
      title: Text(widget.isSetup ? 'Code PIN Contrôle Parental' : 'Déverrouiller le contrôle parental'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (_error != null) ...[
            Text(_error!, style: const TextStyle(color: VisioTheme.danger)),
            const SizedBox(height: 10),
          ],
          if (widget.isSetup && hasPin) ...[
            TextField(
              controller: _currentPinController,
              obscureText: true,
              maxLength: 4,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Code PIN actuel'),
            ),
            const SizedBox(height: 10),
          ],
          TextField(
            controller: _pinController,
            obscureText: true,
            maxLength: 4,
            autofocus: true,
            keyboardType: TextInputType.number,
            onSubmitted: (_) => _submit(),
            decoration: InputDecoration(
              labelText: widget.isSetup ? 'Nouveau code PIN (4 chiffres)' : 'Code PIN (4 chiffres)',
            ),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Annuler')),
        ElevatedButton(
          onPressed: _loading ? null : _submit,
          child: Text(widget.isSetup ? 'Enregistrer' : 'Valider'),
        ),
      ],
    );
  }
}
