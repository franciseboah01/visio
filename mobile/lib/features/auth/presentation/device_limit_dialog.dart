import 'package:flutter/material.dart';

import '../../../app/theme.dart';
import '../models/auth_models.dart';

class DeviceLimitDialog extends StatelessWidget {
  const DeviceLimitDialog({super.key, required this.conflict});

  final DeviceLimitConflict conflict;

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: VisioTheme.surface,
      title: Row(
        children: [
          const Icon(Icons.devices_other, color: VisioTheme.warning),
          const SizedBox(width: 10),
          Expanded(child: Text('Limite de ${conflict.maxDevices} appareils atteinte')),
        ],
      ),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Votre compte est déjà connecté sur ${conflict.maxDevices} appareils. '
              'Choisissez l\'appareil à déconnecter pour vous connecter ici :',
              style: const TextStyle(color: Colors.white70),
            ),
            const SizedBox(height: 16),
            ...conflict.activeDevices.map(
              (device) => Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  leading: Icon(_platformIcon(device.platform), color: VisioTheme.primary),
                  title: Text(device.deviceName),
                  subtitle: Text(device.platformLabel),
                  trailing: ElevatedButton(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: VisioTheme.danger,
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    ),
                    onPressed: () => Navigator.of(context).pop(device.id),
                    child: const Text('Remplacer'),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(null),
          child: const Text('Annuler'),
        ),
      ],
    );
  }

  IconData _platformIcon(String platform) {
    return switch (platform) {
      'android_tv' => Icons.tv,
      'windows' => Icons.desktop_windows,
      'android_mobile' || 'ios' => Icons.smartphone,
      _ => Icons.devices,
    };
  }
}
