import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/painting.dart';
import 'package:flutter_cache_manager/flutter_cache_manager.dart';

/// Shared disk + memory image cache — faster repeat opens, home→detail prefetch.
class ImageCacheService {
  ImageCacheService._();

  static const key = 'fosImageCacheV2';

  static final CacheManager manager = CacheManager(
    Config(
      key,
      stalePeriod: const Duration(days: 30),
      maxNrOfCacheObjects: 800,
      repo: JsonCacheInfoRepository(databaseName: key),
      fileService: HttpFileService(),
    ),
  );

  /// Call once at app start.
  static void configureMemoryCache() {
    final cache = PaintingBinding.instance.imageCache;
    cache.maximumSize = 250;
    cache.maximumSizeBytes = 120 << 20; // ~120 MB
  }

  static String normalize(String? url) {
    if (url == null) return '';
    final u = url.trim().replaceAll('\\/', '/');
    if (u.isEmpty || u == 'null') return '';
    return u;
  }

  /// Fire-and-forget prefetch (parallel, capped).
  static void prefetch(Iterable<String?> urls, {int limit = 40}) {
    final seen = <String>{};
    var n = 0;
    for (final raw in urls) {
      final url = normalize(raw);
      if (url.isEmpty || !url.startsWith('http') || !seen.add(url)) continue;
      manager.downloadFile(url).then((_) {}, onError: (_) {});
      n++;
      if (n >= limit) break;
    }
  }

  /// Awaitable prefetch for splash warmup (capped by timeout so splash never hangs).
  static Future<void> prefetchAndWait(
    Iterable<String?> urls, {
    int limit = 18,
    Duration timeout = const Duration(milliseconds: 2200),
  }) async {
    final seen = <String>{};
    final tasks = <Future<void>>[];
    for (final raw in urls) {
      final url = normalize(raw);
      if (url.isEmpty || !url.startsWith('http') || !seen.add(url)) continue;
      tasks.add(manager.downloadFile(url).then((_) {}, onError: (_) {}));
      if (tasks.length >= limit) break;
    }
    if (tasks.isEmpty) return;
    await Future.wait(tasks).timeout(timeout, onTimeout: () => <void>[]);
  }

  static void prefetchProduct(Map<String, dynamic>? product) {
    if (product == null) return;
    final urls = <String?>[
      product['image']?.toString(),
      product['banner']?.toString(),
      product['main_image']?.toString(),
    ];
    final images = product['images'];
    if (images is List) {
      for (final img in images) {
        if (img is Map) {
          urls.add(img['url']?.toString() ?? img['image_url']?.toString());
        } else {
          urls.add(img?.toString());
        }
      }
    }
    prefetch(urls, limit: 8);
  }

  static void prefetchProducts(Iterable<Map<String, dynamic>> products,
      {int limit = 36}) {
    final urls = <String?>[];
    for (final p in products) {
      urls.add(p['image']?.toString());
      urls.add(p['banner']?.toString());
      if (urls.length >= limit) break;
    }
    prefetch(urls, limit: limit);
  }

  static ImageProvider provider(String url, {String? cacheKey}) {
    return CachedNetworkImageProvider(
      normalize(url),
      cacheKey: cacheKey ?? normalize(url),
      cacheManager: manager,
    );
  }
}
