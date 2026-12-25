class VisioUser {
  const VisioUser({
    required this.id,
    required this.phone,
    this.name,
    required this.isActive,
    required this.parentalEnabled,
    required this.hasParentalPin,
  });

  final int id;
  final String phone;
  final String? name;
  final bool isActive;
  final bool parentalEnabled;
  final bool hasParentalPin;

  factory VisioUser.fromJson(Map<String, dynamic> json) {
    return VisioUser(
      id: (json['id'] as num).toInt(),
      phone: (json['phone'] ?? '').toString(),
      name: json['name']?.toString(),
      isActive: json['is_active'] == true,
      parentalEnabled: json['parental_enabled'] == true,
      hasParentalPin: json['has_parental_pin'] == true,
    );
  }
}

class VisioSubscription {
  const VisioSubscription({
    required this.id,
    required this.status,
    required this.statusLabel,
    required this.planName,
    this.startsAt,
    this.endsAt,
    this.graceEndsAt,
    required this.daysRemaining,
    required this.canWatch,
  });

  final int id;
  final String status; // trial, active, grace_period, expired, suspended
  final String statusLabel;
  final String planName;
  final DateTime? startsAt;
  final DateTime? endsAt;
  final DateTime? graceEndsAt;
  final int daysRemaining;
  final bool canWatch;

  bool get isTrial => status == 'trial';
  bool get isGracePeriod => status == 'grace_period';
  bool get isExpired => status == 'expired' || status == 'suspended';

  factory VisioSubscription.fromJson(Map<String, dynamic> json) {
    return VisioSubscription(
      id: (json['id'] as num).toInt(),
      status: (json['status'] ?? 'expired').toString(),
      statusLabel: (json['status_label'] ?? '').toString(),
      planName: (json['plan_name'] ?? 'Essai gratuit').toString(),
      startsAt: json['starts_at'] != null ? DateTime.tryParse(json['starts_at'].toString()) : null,
      endsAt: json['ends_at'] != null ? DateTime.tryParse(json['ends_at'].toString()) : null,
      graceEndsAt: json['grace_ends_at'] != null ? DateTime.tryParse(json['grace_ends_at'].toString()) : null,
      daysRemaining: (json['days_remaining'] as num?)?.toInt() ?? 0,
      canWatch: json['can_watch'] == true,
    );
  }
}

class VisioDevice {
  const VisioDevice({
    required this.id,
    required this.deviceId,
    required this.deviceName,
    required this.platform,
    required this.platformLabel,
    this.appVersion,
    this.lastSeenAt,
    this.isCurrent = false,
  });

  final int id;
  final String deviceId;
  final String deviceName;
  final String platform;
  final String platformLabel;
  final String? appVersion;
  final DateTime? lastSeenAt;
  final bool isCurrent;

  factory VisioDevice.fromJson(Map<String, dynamic> json) {
    return VisioDevice(
      id: (json['id'] as num).toInt(),
      deviceId: (json['device_id'] ?? '').toString(),
      deviceName: (json['device_name'] ?? 'Appareil').toString(),
      platform: (json['platform'] ?? 'other').toString(),
      platformLabel: (json['platform_label'] ?? json['platform'] ?? '').toString(),
      appVersion: json['app_version']?.toString(),
      lastSeenAt: json['last_seen_at'] != null ? DateTime.tryParse(json['last_seen_at'].toString()) : null,
      isCurrent: json['is_current'] == true,
    );
  }
}

class DeviceLimitConflict {
  const DeviceLimitConflict({
    required this.message,
    required this.maxDevices,
    required this.activeDevices,
  });

  final String message;
  final int maxDevices;
  final List<VisioDevice> activeDevices;
}
