class VisioPlan {
  const VisioPlan({
    required this.id,
    required this.code,
    required this.name,
    required this.durationDays,
    required this.priceFcfa,
    required this.formattedPrice,
  });

  final int id;
  final String code;
  final String name;
  final int durationDays;
  final int priceFcfa;
  final String formattedPrice;

  factory VisioPlan.fromJson(Map<String, dynamic> json) {
    return VisioPlan(
      id: (json['id'] as num).toInt(),
      code: (json['code'] ?? '').toString(),
      name: (json['name'] ?? '').toString(),
      durationDays: (json['duration_days'] as num).toInt(),
      priceFcfa: (json['price_fcfa'] as num).toInt(),
      formattedPrice: (json['formatted_price'] ?? '${json['price_fcfa']} FCFA').toString(),
    );
  }
}

class PlansPayload {
  const PlansPayload({
    required this.currency,
    required this.trialDays,
    required this.graceDays,
    required this.maxDevices,
    required this.paymentInstructions,
    required this.plans,
  });

  final String currency;
  final int trialDays;
  final int graceDays;
  final int maxDevices;
  final String paymentInstructions;
  final List<VisioPlan> plans;

  factory PlansPayload.fromJson(Map<String, dynamic> json) {
    final list = (json['plans'] as List<dynamic>? ?? [])
        .map((e) => VisioPlan.fromJson(e as Map<String, dynamic>))
        .toList();

    return PlansPayload(
      currency: (json['currency'] ?? 'XOF').toString(),
      trialDays: (json['trial_days'] as num?)?.toInt() ?? 0,
      graceDays: (json['grace_days'] as num?)?.toInt() ?? 0,
      maxDevices: (json['max_devices'] as num?)?.toInt() ?? 2,
      paymentInstructions: (json['payment_instructions'] ?? '').toString(),
      plans: list,
    );
  }
}
