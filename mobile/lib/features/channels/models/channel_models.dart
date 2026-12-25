class TvCategory {
  const TvCategory({
    required this.id,
    required this.name,
    required this.slug,
    required this.isAdult,
    required this.channelsCount,
    this.icon,
  });

  final int id;
  final String name;
  final String slug;
  final bool isAdult;
  final int channelsCount;
  final String? icon;

  factory TvCategory.fromJson(Map<String, dynamic> json) {
    return TvCategory(
      id: (json['id'] as num).toInt(),
      name: (json['name'] ?? '').toString(),
      slug: (json['slug'] ?? '').toString(),
      isAdult: json['is_adult'] == true,
      channelsCount: (json['channels_count'] as num?)?.toInt() ?? 0,
      icon: json['icon']?.toString(),
    );
  }
}

class EpgSlot {
  const EpgSlot({
    required this.title,
    this.description,
    this.startsAt,
    this.endsAt,
    this.isLive = false,
  });

  final String title;
  final String? description;
  final DateTime? startsAt;
  final DateTime? endsAt;
  final bool isLive;

  factory EpgSlot.fromJson(Map<String, dynamic> json) {
    return EpgSlot(
      title: (json['title'] ?? '').toString(),
      description: json['description']?.toString(),
      startsAt: json['starts_at'] != null ? DateTime.tryParse(json['starts_at'].toString()) : null,
      endsAt: json['ends_at'] != null ? DateTime.tryParse(json['ends_at'].toString()) : null,
      isLive: json['is_live'] == true,
    );
  }
}

class TvChannel {
  const TvChannel({
    required this.id,
    this.channelNumber,
    required this.displayName,
    this.logo,
    this.categoryId,
    this.categoryName,
    this.country,
    this.quality,
    required this.isAdult,
    required this.isFavorite,
    required this.healthStatus,
    this.currentProgram,
    this.nextProgram,
  });

  final int id;
  final int? channelNumber;
  final String displayName;
  final String? logo;
  final int? categoryId;
  final String? categoryName;
  final String? country;
  final String? quality;
  final bool isAdult;
  final bool isFavorite;
  final String healthStatus;
  final EpgSlot? currentProgram;
  final EpgSlot? nextProgram;

  TvChannel copyWith({bool? isFavorite}) {
    return TvChannel(
      id: id,
      channelNumber: channelNumber,
      displayName: displayName,
      logo: logo,
      categoryId: categoryId,
      categoryName: categoryName,
      country: country,
      quality: quality,
      isAdult: isAdult,
      isFavorite: isFavorite ?? this.isFavorite,
      healthStatus: healthStatus,
      currentProgram: currentProgram,
      nextProgram: nextProgram,
    );
  }

  factory TvChannel.fromJson(Map<String, dynamic> json) {
    return TvChannel(
      id: (json['id'] as num).toInt(),
      channelNumber: (json['channel_number'] as num?)?.toInt(),
      displayName: (json['display_name'] ?? '').toString(),
      logo: json['logo']?.toString(),
      categoryId: (json['category_id'] as num?)?.toInt(),
      categoryName: json['category_name']?.toString(),
      country: json['country']?.toString(),
      quality: json['quality']?.toString(),
      isAdult: json['is_adult'] == true,
      isFavorite: json['is_favorite'] == true,
      healthStatus: (json['health_status'] ?? 'unknown').toString(),
      currentProgram: json['current_program'] is Map<String, dynamic>
          ? EpgSlot.fromJson(json['current_program'] as Map<String, dynamic>)
          : null,
      nextProgram: json['next_program'] is Map<String, dynamic>
          ? EpgSlot.fromJson(json['next_program'] as Map<String, dynamic>)
          : null,
    );
  }
}

class StreamPayload {
  const StreamPayload({
    required this.channelId,
    required this.displayName,
    required this.streamUrl,
    required this.headers,
    this.logo,
    this.quality,
  });

  final int channelId;
  final String displayName;
  final String streamUrl;
  final Map<String, String> headers;
  final String? logo;
  final String? quality;

  factory StreamPayload.fromJson(Map<String, dynamic> json) {
    final rawHeaders = json['headers'];
    final headers = <String, String>{};
    if (rawHeaders is Map) {
      rawHeaders.forEach((key, value) {
        if (key != null && value != null) {
          headers[key.toString()] = value.toString();
        }
      });
    }

    return StreamPayload(
      channelId: (json['channel_id'] as num).toInt(),
      displayName: (json['display_name'] ?? '').toString(),
      streamUrl: (json['stream_url'] ?? '').toString(),
      headers: headers,
      logo: json['logo']?.toString(),
      quality: json['quality']?.toString(),
    );
  }
}
