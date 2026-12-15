import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import '../../../core/designsystem/colors.dart';

/// A half-width template tile for the two-column grid: a small mock of the
/// site (its colours, headline and hero photo) with the name below. Tapping it
/// opens the live preview, where the template is used.
class TemplateGridCard extends StatelessWidget {
  final Map<String, dynamic> template;
  final VoidCallback onTap;
  final bool isLocked;

  const TemplateGridCard({
    super.key,
    required this.template,
    required this.onTap,
    this.isLocked = false,
  });

  static const _fallbackImage =
      'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?auto=format&fit=crop&w=800&q=70';

  Map<String, dynamic>? get _document {
    final doc = template['active_version']?['document'] ?? template['document'];
    return doc is Map<String, dynamic> ? doc : null;
  }

  Map<String, dynamic> get _heroProps {
    final sections = _document?['pages']?[0]?['sections'];
    if (sections is List) {
      for (final s in sections) {
        if (s is Map && s['component'] == 'hero' && s['props'] is Map) {
          return Map<String, dynamic>.from(s['props'] as Map);
        }
      }
    }
    return const {};
  }

  Map<String, dynamic> get _heroSection {
    final sections = _document?['pages']?[0]?['sections'];
    if (sections is List) {
      for (final s in sections) {
        if (s is Map && s['component'] == 'hero') {
          return Map<String, dynamic>.from(s);
        }
      }
    }
    return const {};
  }

  /// The hero layout decides the shape of the mock, so templates that are
  /// laid out differently also look different in the grid.
  String get _layout {
    final variant = _heroSection['variant']?.toString() ?? 'centered';
    if (variant == 'fullbleed' && _heroProps['image'] != null) {
      return 'fullbleed';
    }
    if (variant == 'split_image' || variant == 'split_reverse') return variant;
    if (variant == 'minimal') return 'minimal';
    return 'centered';
  }

  Map<String, dynamic> get _typography {
    final t = _document?['site']?['theme']?['typography'];
    return t is Map ? Map<String, dynamic>.from(t) : const {};
  }

  bool get _upperHeadings => _typography['headingCase'] == 'upper';

  static const _serifFamilies = [
    'serif',
    'georgia',
    'lora',
    'fraunces',
    'playfair',
    'cormorant',
    'garamond',
    'merriweather',
    'libre baskerville',
    'dm serif',
    'instrument serif',
    'bodoni',
    'prata',
  ];

  /// No web fonts in the app: a serif heading font is drawn in Georgia, any
  /// other in the system sans, which is close enough to tell them apart.
  String? get _headingFont {
    final family = (_typography['headingFamily'] ?? '')
        .toString()
        .toLowerCase();
    return _serifFamilies.any(family.contains) ? 'Georgia' : null;
  }

  double get _cornerRadius {
    final r =
        _document?['site']?['theme']?['spacing']?['borderRadius']?['large'];
    final px = double.tryParse(
      (r ?? '').toString().replaceAll(RegExp(r'[^0-9.]'), ''),
    );
    if (px == null) return 10;
    final value = r.toString().contains('rem') ? px * 6 : px / 2;
    return value.clamp(0, 14).toDouble();
  }

  /// Up to three photos from the first gallery, for layouts that show more
  /// than the hero.
  List<String> get _galleryImages {
    final sections = _document?['pages']?[0]?['sections'];
    if (sections is! List) return const [];
    for (final s in sections) {
      if (s is Map && s['component'] == 'gallery' && s['props'] is Map) {
        final items = (s['props'] as Map)['items'];
        if (items is List) {
          return items
              .map((i) => i is Map ? (i['src'] ?? i['url'])?.toString() : null)
              .whereType<String>()
              .where((u) => u.isNotEmpty)
              .take(3)
              .map(_sized)
              .toList();
        }
      }
    }
    return const [];
  }

  String get _headline {
    final raw =
        template['headline'] ??
        _heroProps['headline'] ??
        template['name'] ??
        '';
    return raw.toString().replaceAll(RegExp(r'<br\s*/?>'), '\n').trim();
  }

  String get _imageUrl {
    final previews = template['preview_images'];
    if (previews is List &&
        previews.isNotEmpty &&
        '${previews.first}'.isNotEmpty) {
      return _sized(previews.first.toString());
    }
    final img = _heroProps['image'];
    final src = img is Map ? img['src']?.toString() : img?.toString();
    return src != null && src.isNotEmpty ? _sized(src) : _fallbackImage;
  }

  /// Grid tiles are small: ask Unsplash for a smaller image than the 1200px
  /// one the full preview uses.
  static String _sized(String url) {
    if (!url.contains('images.unsplash.com')) return url;
    return url
        .replaceAll(RegExp(r'w=\d+'), 'w=600')
        .replaceAll(RegExp(r'q=\d+'), 'q=70');
  }

  Color _themeColor(String key, Color fallback) {
    final value =
        template[key == 'primary' ? 'primaryColor' : 'bgColor'] ??
        _document?['site']?['theme']?['colors']?[key];
    if (value is! String) return fallback;
    final hex = value.replaceAll('#', '');
    final parsed = int.tryParse(hex.length == 6 ? 'FF$hex' : hex, radix: 16);
    return parsed == null ? fallback : Color(parsed);
  }

  Widget _photo(String url, Color primary, Color onBg, {double? radius}) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius ?? _cornerRadius),
      child: Image.network(
        url,
        width: double.infinity,
        height: double.infinity,
        fit: BoxFit.cover,
        errorBuilder: (context, error, stack) => Container(
          color: primary.withValues(alpha: 0.15),
          alignment: Alignment.center,
          child: Icon(LucideIcons.image, color: onBg.withValues(alpha: 0.5)),
        ),
      ),
    );
  }

  Widget _topBar(String name, Color onBg) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
      child: Row(
        children: [
          Expanded(
            child: Text(
              _upperHeadings ? name.toUpperCase() : name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 9.5,
                fontWeight: FontWeight.w700,
                fontFamily: _headingFont,
                color: onBg,
              ),
            ),
          ),
          Icon(LucideIcons.menu, size: 11, color: onBg),
        ],
      ),
    );
  }

  Widget _headlineText(
    Color color, {
    double size = 14,
    int maxLines = 3,
    TextAlign align = TextAlign.start,
  }) {
    return Text(
      _upperHeadings ? _headline.toUpperCase() : _headline,
      maxLines: maxLines,
      overflow: TextOverflow.ellipsis,
      textAlign: align,
      style: TextStyle(
        fontFamily: _headingFont,
        fontSize: _upperHeadings ? size * 0.92 : size,
        height: 1.12,
        letterSpacing: _upperHeadings ? 0.3 : null,
        fontWeight: _upperHeadings ? FontWeight.w800 : FontWeight.w700,
        color: color,
      ),
    );
  }

  Widget _button(Color primary) {
    return Container(
      width: 46,
      height: 12,
      decoration: BoxDecoration(
        color: primary,
        borderRadius: BorderRadius.circular(_cornerRadius.clamp(0, 6)),
      ),
    );
  }

  Widget _buildMock(String name, Color bg, Color primary, Color onBg) {
    switch (_layout) {
      case 'fullbleed':
        return Stack(
          fit: StackFit.expand,
          children: [
            _photo(_imageUrl, primary, onBg, radius: 0),
            const DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Color(0x14000000), Color(0xC7000000)],
                ),
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _topBar(name, Colors.white),
                const Spacer(),
                Padding(
                  padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
                  child: _headlineText(Colors.white, size: 15),
                ),
                Padding(
                  padding: const EdgeInsets.only(left: 12, bottom: 14),
                  child: _button(primary),
                ),
              ],
            ),
          ],
        );
      case 'split_image':
      case 'split_reverse':
        final text = Expanded(
          flex: 11,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              _headlineText(onBg, size: 11.5, maxLines: 5),
              const SizedBox(height: 8),
              _button(primary),
            ],
          ),
        );
        final image = Expanded(
          flex: 9,
          child: _photo(_imageUrl, primary, onBg),
        );
        final reverse = _layout == 'split_reverse';
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _topBar(name, onBg),
            Expanded(
              flex: 5,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 10, 10, 8),
                child: Row(
                  children: reverse
                      ? [image, const SizedBox(width: 8), text]
                      : [text, const SizedBox(width: 8), image],
                ),
              ),
            ),
            // A hint of the next section: three small cards.
            Expanded(
              flex: 2,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 0, 10, 10),
                child: Row(
                  children: List.generate(
                    3,
                    (i) => Expanded(
                      child: Container(
                        margin: EdgeInsets.only(left: i == 0 ? 0 : 5),
                        decoration: BoxDecoration(
                          color: onBg.withValues(alpha: 0.07),
                          borderRadius: BorderRadius.circular(
                            _cornerRadius.clamp(0, 8),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        );
      case 'minimal':
        final photos = _galleryImages.isNotEmpty ? _galleryImages : [_imageUrl];
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _topBar(name, onBg),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 14, 12, 6),
              child: _headlineText(onBg, size: 17, maxLines: 4),
            ),
            Padding(
              padding: const EdgeInsets.only(left: 12, bottom: 10),
              child: Container(width: 22, height: 2, color: primary),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
                child: photos.length >= 3
                    ? Row(
                        children: [
                          Expanded(
                            flex: 3,
                            child: _photo(photos[0], primary, onBg),
                          ),
                          const SizedBox(width: 4),
                          Expanded(
                            flex: 2,
                            child: Column(
                              children: [
                                Expanded(
                                  child: _photo(photos[1], primary, onBg),
                                ),
                                const SizedBox(height: 4),
                                Expanded(
                                  child: _photo(photos[2], primary, onBg),
                                ),
                              ],
                            ),
                          ),
                        ],
                      )
                    : _photo(photos.first, primary, onBg),
              ),
            ),
          ],
        );
      default:
        return Column(
          children: [
            _topBar(name, onBg),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 12, 12, 8),
              child: _headlineText(onBg, size: 13.5, align: TextAlign.center),
            ),
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: _button(primary),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
                child: _photo(_imageUrl, primary, onBg),
              ),
            ),
          ],
        );
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = AppColors.isDark(context);
    final name = (template['name'] ?? 'Template').toString();
    final industry = (template['industry'] ?? '').toString();
    final bg = _themeColor('background', const Color(0xFFFAF6EE));
    final primary = _themeColor('primary', const Color(0xFF0F172A));
    final onBg = bg.computeLuminance() < 0.45
        ? Colors.white
        : const Color(0xFF18181B);

    return Semantics(
      button: true,
      label: '$name. ${'templates_preview'.tr}',
      child: GestureDetector(
        onTap: onTap,
        behavior: HitTestBehavior.opaque,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AspectRatio(
              aspectRatio: 3 / 4,
              child: Container(
                clipBehavior: Clip.antiAlias,
                decoration: BoxDecoration(
                  color: bg,
                  borderRadius: BorderRadius.circular(18),
                  border: Border.all(
                    color: isDark
                        ? const Color(0xFF334155)
                        : const Color(0xFF0F172A).withValues(alpha: 0.08),
                  ),
                ),
                child: Stack(
                  children: [
                    Positioned.fill(child: _buildMock(name, bg, primary, onBg)),
                    if (isLocked)
                      Positioned(
                        top: 8,
                        right: 8,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 7,
                            vertical: 3,
                          ),
                          decoration: BoxDecoration(
                            color: const Color(0xFF7C5CFF),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: const Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                LucideIcons.lock,
                                size: 10,
                                color: Colors.white,
                              ),
                              SizedBox(width: 3),
                              Text(
                                'PRO',
                                style: TextStyle(
                                  fontSize: 9,
                                  fontWeight: FontWeight.w800,
                                  color: Colors.white,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 8),
            Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w700,
                color: isDark ? Colors.white : const Color(0xFF0F172A),
              ),
            ),
            if (industry.isNotEmpty)
              Text(
                industry,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 11.5,
                  color: isDark
                      ? const Color(0xFF94A3B8)
                      : const Color(0xFF64748B),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
