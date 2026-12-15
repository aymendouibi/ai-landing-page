import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import 'site_style_presets.dart';

/// The steps before the editor when a site is made from scratch or from a
/// template: 1. name the site, 2. pick colours and fonts. [onCreate] makes the
/// site and opens the editor (replacing this screen).
class SiteSetupScreen extends StatefulWidget {
  /// The document the site starts from: the template's, or the blank one.
  final Map<String, dynamic> baseDocument;

  /// True when starting from a template: the first colour and font options
  /// keep the template's own, and are selected by default.
  final bool fromTemplate;
  final String initialName;
  final Future<void> Function(SiteSetupResult result) onCreate;

  const SiteSetupScreen({
    super.key,
    required this.baseDocument,
    required this.fromTemplate,
    required this.onCreate,
    this.initialName = '',
  });

  static Future<void> open({
    required Map<String, dynamic> baseDocument,
    required bool fromTemplate,
    required Future<void> Function(SiteSetupResult result) onCreate,
    String initialName = '',
  }) async {
    await Get.to(
      () => SiteSetupScreen(
        baseDocument: baseDocument,
        fromTemplate: fromTemplate,
        onCreate: onCreate,
        initialName: initialName,
      ),
    );
  }

  @override
  State<SiteSetupScreen> createState() => _SiteSetupScreenState();
}

class _SiteSetupScreenState extends State<SiteSetupScreen> {
  late final TextEditingController _name;
  int _step = 0;
  SitePalette? _palette;
  SiteFontPair? _fonts;
  late String _language = SiteLanguages.defaultFor(Get.locale?.languageCode);
  bool _creating = false;

  @override
  void initState() {
    super.initState();
    _name = TextEditingController(text: widget.initialName);
    _name.addListener(() => setState(() {}));
    if (!widget.fromTemplate) {
      _palette = SiteStylePresets.palettes.first;
      _fonts = SiteStylePresets.fontPairs.first;
    }
  }

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  String get _trimmedName => _name.text.trim();

  SiteSetupResult get _result => SiteSetupResult(
    name: _trimmedName,
    palette: _palette,
    fonts: _fonts,
    language: _language,
  );

  void _back() {
    if (_creating) return;
    if (_step == 1) {
      setState(() => _step = 0);
    } else {
      Get.back();
    }
  }

  Future<void> _next() async {
    if (_step == 0) {
      if (_trimmedName.isEmpty) return;
      FocusScope.of(context).unfocus();
      setState(() => _step = 1);
      return;
    }
    if (_creating) return;
    setState(() => _creating = true);
    try {
      await widget.onCreate(_result);
    } finally {
      if (mounted) setState(() => _creating = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final ink = isDark ? Colors.white : const Color(0xFF0F172A);
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B);
    final canContinue = _step == 0 ? _trimmedName.isNotEmpty : !_creating;

    return PopScope(
      canPop: _step == 0 && !_creating,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back();
      },
      child: Scaffold(
        backgroundColor: isDark
            ? const Color(0xFF0B0F19)
            : const Color(0xFFF6F8FC),
        body: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                child: Row(
                  children: [
                    IconButton(
                      key: const Key('setup_back'),
                      onPressed: _back,
                      icon: Icon(LucideIcons.arrowLeft, color: ink, size: 20),
                    ),
                    const Spacer(),
                    Text(
                      'setup_step_of'.trParams({
                        'current': '${_step + 1}',
                        'total': '2',
                      }),
                      style: TextStyle(
                        color: muted,
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(width: 12),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 24),
                child: Row(
                  children: List.generate(2, (i) {
                    return Expanded(
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 250),
                        height: 4,
                        margin: EdgeInsets.only(right: i == 0 ? 6 : 0),
                        decoration: BoxDecoration(
                          color: i <= _step
                              ? const Color(0xFF6366F1)
                              : muted.withValues(alpha: 0.25),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                    );
                  }),
                ),
              ),
              Expanded(
                child: AnimatedSwitcher(
                  duration: const Duration(milliseconds: 220),
                  // Keep each step at the top instead of centered.
                  layoutBuilder: (current, previous) => Stack(
                    alignment: Alignment.topCenter,
                    children: [...previous, ?current],
                  ),
                  child: _step == 0
                      ? _buildNameStep(ink, muted, isDark)
                      : _buildStyleStep(ink, muted, isDark),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(24, 8, 24, 16),
                child: SizedBox(
                  width: double.infinity,
                  height: 54,
                  child: ElevatedButton(
                    key: const Key('setup_next'),
                    onPressed: canContinue ? _next : null,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF0F172A),
                      foregroundColor: Colors.white,
                      disabledBackgroundColor: muted.withValues(alpha: 0.3),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16),
                      ),
                      elevation: 0,
                    ),
                    child: _creating
                        ? const SizedBox(
                            width: 22,
                            height: 22,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.4,
                              color: Colors.white,
                            ),
                          )
                        : Text(
                            _step == 0
                                ? 'setup_continue'.tr
                                : 'setup_start_building'.tr,
                            style: const TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildNameStep(Color ink, Color muted, bool isDark) {
    return SingleChildScrollView(
      key: const ValueKey('name_step'),
      padding: const EdgeInsets.fromLTRB(24, 32, 24, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'setup_name_title'.tr,
            style: TextStyle(
              fontSize: 30,
              fontWeight: FontWeight.w800,
              letterSpacing: -0.8,
              height: 1.15,
              color: ink,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            'setup_name_subtitle'.tr,
            style: TextStyle(fontSize: 15, height: 1.4, color: muted),
          ),
          const SizedBox(height: 28),
          TextField(
            key: const Key('setup_name_field'),
            controller: _name,
            autofocus: true,
            maxLength: 60,
            textCapitalization: TextCapitalization.words,
            textInputAction: TextInputAction.next,
            onSubmitted: (_) => _next(),
            style: TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w600,
              color: ink,
            ),
            decoration: InputDecoration(
              hintText: 'setup_name_hint'.tr,
              hintStyle: TextStyle(color: muted.withValues(alpha: 0.6)),
              filled: true,
              fillColor: isDark
                  ? Colors.white.withValues(alpha: 0.06)
                  : Colors.white,
              counterText: '',
              contentPadding: const EdgeInsets.symmetric(
                horizontal: 18,
                vertical: 18,
              ),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(16),
                borderSide: BorderSide(color: muted.withValues(alpha: 0.25)),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(16),
                borderSide: BorderSide(color: muted.withValues(alpha: 0.25)),
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(16),
                borderSide: const BorderSide(
                  color: Color(0xFF6366F1),
                  width: 1.6,
                ),
              ),
            ),
          ),
          const SizedBox(height: 28),
          Text(
            'setup_language_title'.tr,
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
              color: ink,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            widget.fromTemplate
                ? 'setup_language_template_hint'.tr
                : 'setup_language_hint'.tr,
            style: TextStyle(fontSize: 13, height: 1.35, color: muted),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final entry in SiteLanguages.all.entries)
                ChoiceChip(
                  key: Key('setup_language_${entry.key}'),
                  label: Text(entry.value),
                  selected: _language == entry.key,
                  showCheckmark: false,
                  onSelected: (_) => setState(() => _language = entry.key),
                  labelStyle: TextStyle(
                    fontWeight: FontWeight.w600,
                    color: _language == entry.key ? Colors.white : ink,
                  ),
                  selectedColor: const Color(0xFF6366F1),
                  backgroundColor: isDark
                      ? Colors.white.withValues(alpha: 0.06)
                      : Colors.white,
                  side: BorderSide(
                    color: _language == entry.key
                        ? const Color(0xFF6366F1)
                        : muted.withValues(alpha: 0.25),
                  ),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStyleStep(Color ink, Color muted, bool isDark) {
    final previewDoc = _result.applyTo(widget.baseDocument);
    return ListView(
      key: const ValueKey('style_step'),
      padding: const EdgeInsets.fromLTRB(24, 24, 24, 24),
      children: [
        Text(
          'setup_style_title'.tr,
          style: TextStyle(
            fontSize: 30,
            fontWeight: FontWeight.w800,
            letterSpacing: -0.8,
            height: 1.15,
            color: ink,
          ),
        ),
        const SizedBox(height: 8),
        Text(
          'setup_style_subtitle'.tr,
          style: TextStyle(fontSize: 15, height: 1.4, color: muted),
        ),
        const SizedBox(height: 20),
        _SitePreview(document: previewDoc, fonts: _fonts),
        const SizedBox(height: 24),
        _label('setup_colors'.tr, ink),
        const SizedBox(height: 10),
        Wrap(
          spacing: 10,
          runSpacing: 10,
          children: [
            if (widget.fromTemplate)
              _PaletteChip(
                key: const Key('palette_original'),
                label: 'setup_keep_template'.tr,
                colors: _documentColors(widget.baseDocument),
                selected: _palette == null,
                onTap: () => setState(() => _palette = null),
              ),
            for (final p in SiteStylePresets.palettes)
              _PaletteChip(
                key: Key('palette_${p.id}'),
                label: p.nameKey.tr,
                colors: [p.background, p.primary, p.secondary, p.accent],
                selected: _palette?.id == p.id,
                onTap: () => setState(() => _palette = p),
              ),
          ],
        ),
        const SizedBox(height: 24),
        _label('setup_fonts'.tr, ink),
        const SizedBox(height: 10),
        if (widget.fromTemplate)
          _FontTile(
            key: const Key('font_original'),
            label: 'setup_keep_template'.tr,
            families: _documentFonts(widget.baseDocument),
            serif: _isSerif(_documentFonts(widget.baseDocument)),
            selected: _fonts == null,
            onTap: () => setState(() => _fonts = null),
          ),
        for (final f in SiteStylePresets.fontPairs)
          _FontTile(
            key: Key('font_${f.id}'),
            label: f.nameKey.tr,
            families: f.heading == f.body
                ? f.heading
                : '${f.heading} · ${f.body}',
            serif: f.serifHeading,
            selected: _fonts?.id == f.id,
            onTap: () => setState(() => _fonts = f),
          ),
      ],
    );
  }

  Widget _label(String text, Color ink) => Text(
    text,
    style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: ink),
  );

  static List<Color> _documentColors(Map<String, dynamic> doc) {
    final c = doc['site']?['theme']?['colors'];
    if (c is! Map) return const [Colors.white, Colors.black];
    return [
      parseHex(c['background']) ?? Colors.white,
      parseHex(c['primary']) ?? Colors.black,
      parseHex(c['secondary']) ?? Colors.grey,
      parseHex(c['accent']) ?? Colors.grey,
    ];
  }

  static String _documentFonts(Map<String, dynamic> doc) {
    final t = doc['site']?['theme']?['typography'];
    final heading =
        (t is Map ? t['headingFamily'] : null)?.toString() ?? 'Inter';
    final body = (t is Map ? t['bodyFamily'] : null)?.toString() ?? 'Inter';
    return heading == body ? heading : '$heading · $body';
  }
}

Color? parseHex(dynamic value) {
  final s = value?.toString().replaceFirst('#', '') ?? '';
  if (s.length != 6) return null;
  final v = int.tryParse(s, radix: 16);
  return v == null ? null : Color(0xFF000000 | v);
}

const _serifHints = [
  'serif',
  'playfair',
  'fraunces',
  'lora',
  'cormorant',
  'garamond',
  'baskerville',
  'marcellus',
];

bool _isSerif(String families) {
  final heading = families.split('·').first.toLowerCase();
  return _serifHints.any(heading.contains);
}

/// A small mock of the site's top in the chosen colours and font style.
class _SitePreview extends StatelessWidget {
  final Map<String, dynamic> document;
  final SiteFontPair? fonts;

  const _SitePreview({required this.document, required this.fonts});

  @override
  Widget build(BuildContext context) {
    final site = document['site'] as Map? ?? {};
    final colors = site['theme']?['colors'] as Map? ?? {};
    final text = colors['text'];
    final bg = parseHex(colors['background']) ?? Colors.white;
    final primary = parseHex(colors['primary']) ?? Colors.black;
    final ink =
        parseHex(text is Map ? text['primary'] : text) ??
        const Color(0xFF0F172A);
    final inkMuted =
        parseHex(text is Map ? text['secondary'] : null) ??
        ink.withValues(alpha: 0.7);
    final t = site['theme']?['typography'] as Map? ?? {};
    final serif =
        fonts?.serifHeading ?? _isSerif((t['headingFamily'] ?? '').toString());
    final upper = t['headingCase'] == 'upper';
    final name = (site['name'] ?? '').toString();

    return Container(
      key: const Key('setup_preview'),
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: ink.withValues(alpha: 0.08)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.06),
            blurRadius: 18,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: primary,
                    fontWeight: FontWeight.w700,
                    fontSize: 13,
                  ),
                ),
              ),
              Icon(LucideIcons.menu, size: 16, color: ink),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            upper
                ? 'setup_preview_headline'.tr.toUpperCase()
                : 'setup_preview_headline'.tr,
            style: TextStyle(
              fontFamily: serif ? 'Georgia' : null,
              fontSize: 24,
              height: 1.15,
              fontWeight: serif ? FontWeight.w600 : FontWeight.w800,
              color: ink,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            'setup_preview_body'.tr,
            style: TextStyle(fontSize: 13, height: 1.4, color: inkMuted),
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
            decoration: BoxDecoration(
              color: primary,
              borderRadius: BorderRadius.circular(999),
            ),
            child: Text(
              'setup_preview_button'.tr,
              style: TextStyle(
                color: primary.computeLuminance() > 0.6
                    ? Colors.black
                    : Colors.white,
                fontSize: 12,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _PaletteChip extends StatelessWidget {
  final String label;
  final List<Color> colors;
  final bool selected;
  final VoidCallback onTap;

  const _PaletteChip({
    super.key,
    required this.label,
    required this.colors,
    required this.selected,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        padding: const EdgeInsets.fromLTRB(8, 8, 12, 8),
        decoration: BoxDecoration(
          color: isDark ? Colors.white.withValues(alpha: 0.06) : Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: selected
                ? const Color(0xFF6366F1)
                : (isDark ? Colors.white24 : const Color(0xFFE2E8F0)),
            width: selected ? 2 : 1,
          ),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox(
              width: 14.0 * colors.length + 6,
              height: 22,
              child: Stack(
                children: [
                  for (var i = 0; i < colors.length; i++)
                    Positioned(
                      left: i * 14.0,
                      child: Container(
                        width: 20,
                        height: 20,
                        decoration: BoxDecoration(
                          color: colors[i],
                          shape: BoxShape.circle,
                          border: Border.all(color: Colors.black12),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(width: 6),
            Text(
              label,
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: isDark ? Colors.white : const Color(0xFF0F172A),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _FontTile extends StatelessWidget {
  final String label;
  final String families;
  final bool serif;
  final bool selected;
  final VoidCallback onTap;

  const _FontTile({
    super.key,
    required this.label,
    required this.families,
    required this.serif,
    required this.selected,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final ink = isDark ? Colors.white : const Color(0xFF0F172A);
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        decoration: BoxDecoration(
          color: isDark ? Colors.white.withValues(alpha: 0.06) : Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: selected
                ? const Color(0xFF6366F1)
                : (isDark ? Colors.white24 : const Color(0xFFE2E8F0)),
            width: selected ? 2 : 1,
          ),
        ),
        child: Row(
          children: [
            SizedBox(
              width: 44,
              child: Text(
                'Aa',
                style: TextStyle(
                  fontFamily: serif ? 'Georgia' : null,
                  fontSize: 24,
                  fontWeight: serif ? FontWeight.w600 : FontWeight.w800,
                  color: ink,
                ),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w700,
                      color: ink,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    families,
                    style: TextStyle(
                      fontSize: 12,
                      color: ink.withValues(alpha: 0.55),
                    ),
                  ),
                ],
              ),
            ),
            if (selected)
              const Icon(
                LucideIcons.circleCheck,
                size: 20,
                color: Color(0xFF6366F1),
              ),
          ],
        ),
      ),
    );
  }
}
