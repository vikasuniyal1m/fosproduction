import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../utils/app_colors.dart';
import '../utils/image_cache_service.dart';

enum ImageCacheSize { thumb, card, detail, hero }

/// Cached image — shared disk cache + sized decode for faster list/detail.
class StableCachedImage extends StatelessWidget {
  final String imageUrl;
  final String? cacheKey;
  final BoxFit fit;
  final Color placeholderColor;
  final Color? errorIconColor;
  final double? errorIconSize;
  final bool showLoader;
  final ImageCacheSize size;
  /// Original (full) image — used if the thumbnail URL fails to load.
  final String? fallbackUrl;

  const StableCachedImage({
    super.key,
    required this.imageUrl,
    this.cacheKey,
    this.fit = BoxFit.cover,
    this.placeholderColor = AppColors.backgroundGrey,
    this.errorIconColor,
    this.errorIconSize,
    this.showLoader = true,
    this.size = ImageCacheSize.card,
    this.fallbackUrl,
  });

  Widget _errorTile() {
    return ColoredBox(
      color: placeholderColor,
      child: Center(
        child: Icon(
          Icons.image_not_supported,
          color: errorIconColor ?? AppColors.textTertiary,
          size: errorIconSize ?? 24,
        ),
      ),
    );
  }

  int get _memWidth {
    switch (size) {
      case ImageCacheSize.thumb:
        return 200;
      case ImageCacheSize.card:
        return 420;
      case ImageCacheSize.detail:
        return 900;
      case ImageCacheSize.hero:
        return 1200;
    }
  }

  @override
  Widget build(BuildContext context) {
    final url = ImageCacheService.normalize(imageUrl);
    if (url.isEmpty) {
      return ColoredBox(
        color: placeholderColor,
        child: Center(
          child: Icon(
            Icons.image_not_supported,
            color: errorIconColor ?? AppColors.textTertiary,
            size: errorIconSize ?? 24,
          ),
        ),
      );
    }

    return CachedNetworkImage(
      imageUrl: url,
      cacheKey: cacheKey ?? url,
      cacheManager: ImageCacheService.manager,
      fit: fit,
      fadeInDuration: const Duration(milliseconds: 80),
      fadeOutDuration: Duration.zero,
      useOldImageOnUrlChange: true,
      memCacheWidth: _memWidth,
      filterQuality: FilterQuality.low,
      placeholder: (_, __) => ColoredBox(
        color: placeholderColor,
        child: showLoader
            ? const Center(
                child: SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: AppColors.primary,
                  ),
                ),
              )
            : null,
      ),
      errorWidget: (_, __, ___) {
        final fb = ImageCacheService.normalize(fallbackUrl);
        if (fb.isEmpty || fb == url) return _errorTile();
        // Thumbnail failed — try original image once
        return CachedNetworkImage(
          imageUrl: fb,
          cacheKey: '${cacheKey ?? url}_full',
          cacheManager: ImageCacheService.manager,
          fit: fit,
          fadeInDuration: const Duration(milliseconds: 80),
          memCacheWidth: _memWidth,
          placeholder: (_, __) => ColoredBox(color: placeholderColor),
          errorWidget: (_, __, ___) => _errorTile(),
        );
      },
    );
  }
}
