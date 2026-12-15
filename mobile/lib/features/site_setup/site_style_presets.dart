import 'package:flutter/material.dart';

/// A colour palette a new site can start with. The keys mirror the website
/// document's `site.theme.colors`.
class SitePalette {
  final String id;
  final String nameKey;
  final Color primary;
  final Color secondary;
  final Color accent;
  final Color background;
  final Color surface;
  final Color text;
  final Color textSecondary;

  const SitePalette({
    required this.id,
    required this.nameKey,
    required this.primary,
    required this.secondary,
    required this.accent,
    required this.background,
    required this.surface,
    required this.text,
    required this.textSecondary,
  });

  bool get isDark => background.computeLuminance() < 0.25;

  Map<String, dynamic> toThemeColors() => {
    'primary': _hex(primary),
    'secondary': _hex(secondary),
    'accent': _hex(accent),
    'background': _hex(background),
    'surface': _hex(surface),
    'text': {
      'primary': _hex(text),
      'secondary': _hex(textSecondary),
      'inverse': '#FFFFFF',
    },
  };
}

/// A heading + body font pairing (Google Fonts family names).
class SiteFontPair {
  final String id;
  final String nameKey;
  final String heading;
  final String body;

  /// The app has no web fonts, so previews draw serif pairs in Georgia.
  final bool serifHeading;

  const SiteFontPair({
    required this.id,
    required this.nameKey,
    required this.heading,
    required this.body,
    this.serifHeading = false,
  });
}

/// What the user picked in the setup flow. A null palette or font pair means
/// "keep the template's own".
class SiteSetupResult {
  final String name;
  final SitePalette? palette;
  final SiteFontPair? fonts;

  /// ISO 639-1 code of the language the site is written in.
  final String language;

  const SiteSetupResult({
    required this.name,
    this.palette,
    this.fonts,
    this.language = 'en',
  });

  /// Theme overrides in the website document's shape, or null when the user
  /// kept everything as it is.
  Map<String, dynamic>? get themeOverrides {
    if (palette == null && fonts == null) return null;
    return {
      if (palette != null) 'colors': palette!.toThemeColors(),
      if (fonts != null)
        'typography': {
          'headingFamily': fonts!.heading,
          'bodyFamily': fonts!.body,
        },
    };
  }

  /// Applies the name and the chosen style to a website document in place.
  Map<String, dynamic> applyTo(Map<String, dynamic> document) {
    final doc = Map<String, dynamic>.from(document);
    final site = Map<String, dynamic>.from(doc['site'] as Map? ?? {});
    site['name'] = name;
    final theme = Map<String, dynamic>.from(site['theme'] as Map? ?? {});
    final overrides = themeOverrides;
    if (overrides != null) {
      if (overrides['colors'] != null) theme['colors'] = overrides['colors'];
      if (overrides['typography'] != null) {
        theme['typography'] = {
          ...Map<String, dynamic>.from(theme['typography'] as Map? ?? {}),
          ...overrides['typography'] as Map<String, dynamic>,
        };
      }
    }
    site['theme'] = theme;
    final settings = Map<String, dynamic>.from(
      site['settings'] is Map ? site['settings'] as Map : const {},
    );
    if (fonts != null) {
      settings['googleFonts'] = {fonts!.heading, fonts!.body}.toList();
    }
    settings['language'] = language;
    settings['direction'] = SiteLanguages.isRtl(language) ? 'rtl' : 'ltr';
    site['settings'] = settings;
    doc['site'] = site;

    final nav = doc['navigation'];
    if (nav is Map) {
      final navigation = Map<String, dynamic>.from(nav);
      final logo = Map<String, dynamic>.from(navigation['logo'] as Map? ?? {});
      logo['text'] = name;
      navigation['logo'] = logo;
      doc['navigation'] = navigation;
    }
    return doc;
  }
}

String _hex(Color c) =>
    '#${(c.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0').toUpperCase()}';

class SiteStylePresets {
  static const palettes = <SitePalette>[
    SitePalette(
      id: 'ink',
      nameKey: 'setup_palette_ink',
      primary: Color(0xFF0F172A),
      secondary: Color(0xFF64748B),
      accent: Color(0xFFB85028),
      background: Color(0xFFFFFFFF),
      surface: Color(0xFFF8FAFC),
      text: Color(0xFF0F172A),
      textSecondary: Color(0xFF475569),
    ),
    SitePalette(
      id: 'terracotta',
      nameKey: 'setup_palette_terracotta',
      primary: Color(0xFFB4532A),
      secondary: Color(0xFFD9A07B),
      accent: Color(0xFF2F4F4F),
      background: Color(0xFFFBF6F0),
      surface: Color(0xFFFFFFFF),
      text: Color(0xFF2A1C14),
      textSecondary: Color(0xFF6B5446),
    ),
    SitePalette(
      id: 'sage',
      nameKey: 'setup_palette_sage',
      primary: Color(0xFF4F6B4A),
      secondary: Color(0xFF9BB08F),
      accent: Color(0xFFC48B71),
      background: Color(0xFFF7F7F2),
      surface: Color(0xFFFFFFFF),
      text: Color(0xFF263024),
      textSecondary: Color(0xFF5F6A5B),
    ),
    SitePalette(
      id: 'ocean',
      nameKey: 'setup_palette_ocean',
      primary: Color(0xFF1D4ED8),
      secondary: Color(0xFF60A5FA),
      accent: Color(0xFFF59E0B),
      background: Color(0xFFF8FAFF),
      surface: Color(0xFFFFFFFF),
      text: Color(0xFF0B1B3F),
      textSecondary: Color(0xFF475A80),
    ),
    SitePalette(
      id: 'blush',
      nameKey: 'setup_palette_blush',
      primary: Color(0xFFBE4B6E),
      secondary: Color(0xFFF2B5C4),
      accent: Color(0xFF7C3AED),
      background: Color(0xFFFFF7F8),
      surface: Color(0xFFFFFFFF),
      text: Color(0xFF3B1622),
      textSecondary: Color(0xFF7A5561),
    ),
    SitePalette(
      id: 'sunshine',
      nameKey: 'setup_palette_sunshine',
      primary: Color(0xFFE08A00),
      secondary: Color(0xFFFFD27A),
      accent: Color(0xFF14532D),
      background: Color(0xFFFFFCF3),
      surface: Color(0xFFFFFFFF),
      text: Color(0xFF2B2108),
      textSecondary: Color(0xFF6F6142),
    ),
    SitePalette(
      id: 'midnight',
      nameKey: 'setup_palette_midnight',
      primary: Color(0xFF8B5CF6),
      secondary: Color(0xFF22D3EE),
      accent: Color(0xFFF472B6),
      background: Color(0xFF0B0F1A),
      surface: Color(0xFF151B2B),
      text: Color(0xFFF1F5F9),
      textSecondary: Color(0xFF94A3B8),
    ),
    SitePalette(
      id: 'noir',
      nameKey: 'setup_palette_noir',
      primary: Color(0xFFD4AF37),
      secondary: Color(0xFF8A7A4A),
      accent: Color(0xFFEF4444),
      background: Color(0xFF111111),
      surface: Color(0xFF1C1C1C),
      text: Color(0xFFF5F5F4),
      textSecondary: Color(0xFFA8A29E),
    ),
  ];

  static const fontPairs = <SiteFontPair>[
    SiteFontPair(
      id: 'modern',
      nameKey: 'setup_font_modern',
      heading: 'Inter',
      body: 'Inter',
    ),
    SiteFontPair(
      id: 'elegant',
      nameKey: 'setup_font_elegant',
      heading: 'Playfair Display',
      body: 'Lato',
      serifHeading: true,
    ),
    SiteFontPair(
      id: 'editorial',
      nameKey: 'setup_font_editorial',
      heading: 'Fraunces',
      body: 'Karla',
      serifHeading: true,
    ),
    SiteFontPair(
      id: 'bold',
      nameKey: 'setup_font_bold',
      heading: 'Oswald',
      body: 'Roboto',
    ),
    SiteFontPair(
      id: 'friendly',
      nameKey: 'setup_font_friendly',
      heading: 'Poppins',
      body: 'Nunito',
    ),
    SiteFontPair(
      id: 'tech',
      nameKey: 'setup_font_tech',
      heading: 'Space Grotesk',
      body: 'IBM Plex Sans',
    ),
  ];
}

/// Languages a site can be written in. Names are shown in their own
/// language, so they need no translation. Mirrors the backend's
/// TemplateFirstGenerator::LANGUAGES.
class SiteLanguages {
  static const Map<String, String> all = {
    'en': 'English',
    'fr': 'Français',
    'es': 'Español',
    'de': 'Deutsch',
    'pt': 'Português',
    'it': 'Italiano',
    'nl': 'Nederlands',
    'ar': 'العربية',
    'tr': 'Türkçe',
    'ru': 'Русский',
    'pl': 'Polski',
    'ja': '日本語',
    'zh': '中文',
    'ko': '한국어',
    'hi': 'हिन्दी',
    'id': 'Bahasa Indonesia',
  };

  static bool isRtl(String code) =>
      const {'ar', 'he', 'fa', 'ur'}.contains(code);

  /// The app's language when sites can be written in it, otherwise English.
  static String defaultFor(String? appLanguageCode) =>
      all.containsKey(appLanguageCode) ? appLanguageCode! : 'en';
}
