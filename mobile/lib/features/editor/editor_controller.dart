import 'dart:async';
import 'dart:convert';
import 'dart:io' show Platform;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:image_picker/image_picker.dart';
import '../../core/designsystem/app_snackbar.dart';
import '../../core/storage/session_manager.dart';
import '../../core/services/ad_service.dart';
import '../../core/services/notification_service.dart';
import '../../core/models/uploaded_image.dart';
import '../../core/services/media_asset_service.dart';
import '../../core/network/api_client.dart';
export '../../core/models/uploaded_image.dart';
import '../dashboard/dashboard_controller.dart';
import '../subscription/subscription_view.dart';
import 'ask_ai_review_sheet.dart';
import 'widgets/editor_onboarding.dart';
import '../../core/routes/app_routes.dart';

enum ViewportMode { mobile, tablet, desktop }

class ColorPreset {
  final String name;
  final Color bg;
  final Color aaColor;
  final Color dot1;
  final Color dot2;
  final Map<String, dynamic> themeColors;

  const ColorPreset({
    required this.name,
    required this.bg,
    required this.aaColor,
    required this.dot1,
    required this.dot2,
    required this.themeColors,
  });
}

class FontPreset {
  final String name;
  final String family;
  final TextStyle aaStyle;

  const FontPreset({
    required this.name,
    required this.family,
    required this.aaStyle,
  });
}

class EditorController extends GetxController {
  EditorController() {
    if (Platform.environment.containsKey('FLUTTER_TEST')) {
      MediaAssetService.shared.resetToDefaults();
    }
  }

  String websiteId = '';
  String websiteSubdomain = '';
  WebViewController? webViewController;

  final websiteName = 'Untitled site'.obs;
  final revisionNumber = 1.obs;
  final isSaving = false.obs;
  final isPublishing = false.obs;
  final isLoading = true.obs;
  final viewport = ViewportMode.mobile.obs;
  final isLandscape = false.obs;

  /// Whether the site is live. Drives the "not live yet" prompts on exit and
  /// on the live-link button, so users don't leave thinking they're done.
  final isPublished = false.obs;

  /// True when the editor was opened straight after AI generation: shows the
  /// "your site is ready" card with the next steps instead of the full tour.
  final showWelcomeCard = false.obs;
  bool justCreated = false;

  void toggleLandscape() {
    if (isLandscape.value) {
      setPortrait();
    } else {
      setLandscape();
    }
    SessionManager.setEditorPrefersLandscape(
      isLandscape.value,
    ).catchError((_) {});
  }

  void dismissWelcomeCard() {
    showWelcomeCard.value = false;
  }

  void setLandscape() {
    isLandscape.value = true;
    SystemChrome.setPreferredOrientations([
      DeviceOrientation.landscapeLeft,
      DeviceOrientation.landscapeRight,
    ]);
  }

  void setPortrait() {
    isLandscape.value = false;
    SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
  }

  // Bottom panel state: 0 = Add, 1 = Edit, 2 = Layers, 3 = Design
  final selectedTab = 0.obs;
  final isPanelOpen = false.obs;

  // Showcase keys for guided tour
  final showcaseCanvasKey = GlobalKey();
  final showcaseDockKey = GlobalKey();
  final showcasePublishKey = GlobalKey();

  void openTab(int index) {
    // "Edit" with nothing selected used to land on an empty "select a
    // section" screen. Start on the first section instead so there is
    // always something to edit.
    if (index == 1 &&
        (selectedSectionId.value == null || selectedSectionId.value!.isEmpty) &&
        selectedSectionType.value != 'image') {
      final firstId = _firstSectionId();
      if (firstId != null) {
        selectSection(firstId);
        return;
      }
    }
    selectedTab.value = index;
    isPanelOpen.value = true;
  }

  String? _firstSectionId() {
    final pages = document.value?['pages'] as List?;
    if (pages == null || pages.isEmpty) return null;
    final sections = (pages.first as Map)['sections'] as List?;
    if (sections == null) return null;
    for (final s in sections) {
      if (s is Map && s['visible'] != false && s['id'] is String) {
        return s['id'] as String;
      }
    }
    return null;
  }

  void closePanel() {
    isPanelOpen.value = false;
  }

  // Selected Presets in Design Tab
  final selectedColorPreset = 'Crema'.obs;
  final selectedFontPreset = 'Serif'.obs;

  // AI prompt state & Before/After Review (Images 3 & 4)
  final aiPromptPlaceholder = 'editor_ask_ai_site'.tr.obs;
  final aiPromptController = TextEditingController();
  final isAiEditing = false.obs;

  final isAiReviewActive = false.obs;
  final aiReviewStep = 'prompt'.obs; // 'prompt' (Image 3) or 'review' (Image 4)
  final aiReviewMode = 'After'.obs; // 'Before' or 'After'
  final aiReviewScope =
      'Entire website'.obs; // 'No selection' or 'Entire website'
  final stashedOriginalDoc = Rxn<Map<String, dynamic>>();
  final stashedAiProposedDoc = Rxn<Map<String, dynamic>>();
  final stashedOriginalPalette = 'Crema'.obs;
  final aiChangeDiffs = <Map<String, String>>[].obs;
  final aiCustomPromptController = TextEditingController();
  final aiVariationIndex = 0.obs;

  // Selected element / section details
  final selectedSectionId = RxnString();
  final selectedElementContext = 'Heading in Hero'.obs;
  final selectedElementKey = 'headline'.obs;
  final selectedElementSize = 'Large'.obs; // 'Small', 'Medium', 'Large'

  final textController = TextEditingController();
  final subheadlineController = TextEditingController();

  // CTA & Action properties (Buttons, URLs, Anchors, Badges)
  final ctaTextController = TextEditingController();
  final ctaLinkController = TextEditingController();
  final secondaryCtaTextController = TextEditingController();
  final secondaryCtaLinkController = TextEditingController();
  final badgeController = TextEditingController();

  // Observable collections for dynamic section items
  final testimonialItems = <Map<String, dynamic>>[].obs;
  final statItems = <Map<String, dynamic>>[].obs;
  final featureItems = <Map<String, dynamic>>[].obs;

  // Navigation, Footer, FAQ, Products & Contact properties
  final navLogoTextController = TextEditingController();
  final navLogoSrcController = TextEditingController();
  final faviconController = TextEditingController();
  final faviconUrl = ''.obs;
  final navItems = <Map<String, dynamic>>[].obs;

  final footerCopyrightController = TextEditingController();
  final footerLinks = <Map<String, dynamic>>[].obs;

  final productItems = <Map<String, dynamic>>[].obs;
  final faqItems = <Map<String, dynamic>>[].obs;
  final galleryImages = <Map<String, dynamic>>[].obs;

  final contactEmailController = TextEditingController();
  final contactPhoneController = TextEditingController();
  final contactAddressController = TextEditingController();
  final contactHoursController = TextEditingController();

  // Wix Section Design & Layout Styles (For any section)
  final selectedSectionBackground =
      'default'.obs; // 'default', 'surface', 'dark', 'brand'
  final selectedSectionAlign = 'left'.obs; // 'left', 'center', 'right'
  final selectedSectionPadding =
      'normal'.obs; // 'compact', 'normal', 'spacious'

  // Wix Universal Properties Inspector (Allows modifying literally ANY key/value)
  final customProps = <String, dynamic>{}.obs;

  // Image Workflow & Uploads (Screenshots from user)
  static const int maxImageUploadLimit = MediaAssetService.maxImageUploadLimit;

  final uploadedImages = MediaAssetService.shared.uploadedImages;

  final selectedUploadImageId = 'img_1'.obs;
  final isUploadingImage = false.obs;
  final isAddingImageSubView = false.obs;
  final isReplacingImageMode = false.obs;
  final isGeneratingAltText = false.obs;

  final selectedSectionType = 'hero'.obs;
  final selectedImageProps = <String, dynamic>{}.obs;
  final selectedImageFit = 'crop'.obs;
  final altTextController = TextEditingController();

  String get selectedImageFilename =>
      selectedImageProps['filename']?.toString() ?? 'café-interior.jpg';
  String get selectedImageUrl =>
      selectedImageProps['url']?.toString() ??
      'https://images.unsplash.com/photo-1554118811-1e0d58224f24?auto=format&fit=crop&w=1200&q=80';

  final document = Rxn<Map<String, dynamic>>();

  // Undo / Redo history stacks
  final undoStack = <Map<String, dynamic>>[].obs;
  final redoStack = <Map<String, dynamic>>[].obs;

  Timer? _saveDebounceTimer;

  bool get canUndo => undoStack.isNotEmpty;
  bool get canRedo => redoStack.isNotEmpty;

  String get siteDomain {
    final clean = websiteName.value.toLowerCase().replaceAll(
      RegExp(r'[^a-z0-9]'),
      '',
    );
    return clean.isEmpty ? 'lumencoffee.com' : '$clean.com';
  }

  String get liveSiteUrl {
    final sub = websiteSubdomain.isNotEmpty
        ? websiteSubdomain
        : websiteName.value.toLowerCase().replaceAll(RegExp(r'[^a-z0-9]'), '');
    final clean = sub.isEmpty ? 'lumen-coffee' : sub;
    return 'https://www.ai-landing-page.xyz/sites/$clean';
  }

  // Curated Design Presets (Screenshot from user)
  final colorPresets = const [
    ColorPreset(
      name: 'Crema',
      bg: Color(0xFFFAF6F0),
      aaColor: Color(0xFF0F172A),
      dot1: Color(0xFFB85028),
      dot2: Color(0xFFEFE8DE),
      themeColors: {
        'primary': '#B85028',
        'secondary': '#78716C',
        'accent': '#D97706',
        'background': '#FAF6F0',
        'surface': '#FFFFFF',
        'text': {
          'primary': '#0F172A',
          'secondary': '#78716C',
          'inverse': '#FFFFFF',
        },
      },
    ),
    ColorPreset(
      name: 'Espresso',
      bg: Color(0xFF1C1917),
      aaColor: Colors.white,
      dot1: Color(0xFFEA580C),
      dot2: Color(0xFF292524),
      themeColors: {
        'primary': '#D97706',
        'secondary': '#A8A29E',
        'accent': '#EA580C',
        'background': '#1C1917',
        'surface': '#292524',
        'text': {
          'primary': '#F5F5F4',
          'secondary': '#A8A29E',
          'inverse': '#0F172A',
        },
      },
    ),
    ColorPreset(
      name: 'Midnight',
      bg: Color(0xFF0B0F17),
      aaColor: Colors.white,
      dot1: Color(0xFF38BDF8),
      dot2: Color(0xFF1E293B),
      themeColors: {
        'primary': '#38BDF8',
        'secondary': '#94A3B8',
        'accent': '#818CF8',
        'background': '#0B0F17',
        'surface': '#1E293B',
        'text': {
          'primary': '#F8FAFC',
          'secondary': '#94A3B8',
          'inverse': '#0B0F17',
        },
      },
    ),
    ColorPreset(
      name: 'Matcha',
      bg: Color(0xFFF0FDF4),
      aaColor: Color(0xFF14532D),
      dot1: Color(0xFF15803D),
      dot2: Color(0xFFDCFCE7),
      themeColors: {
        'primary': '#15803D',
        'secondary': '#16A34A',
        'accent': '#22C55E',
        'background': '#F0FDF4',
        'surface': '#FFFFFF',
        'text': {
          'primary': '#14532D',
          'secondary': '#15803D',
          'inverse': '#FFFFFF',
        },
      },
    ),
    ColorPreset(
      name: 'Riviera',
      bg: Color(0xFFF0F7FF),
      aaColor: Color(0xFF1E3A8A),
      dot1: Color(0xFF2563EB),
      dot2: Color(0xFFDBEAFE),
      themeColors: {
        'primary': '#2563EB',
        'secondary': '#0284C7',
        'accent': '#06B6D4',
        'background': '#F0F7FF',
        'surface': '#FFFFFF',
        'text': {
          'primary': '#0F172A',
          'secondary': '#64748B',
          'inverse': '#FFFFFF',
        },
      },
    ),
    ColorPreset(
      name: 'Blush',
      bg: Color(0xFFFFF1F2),
      aaColor: Color(0xFF881337),
      dot1: Color(0xFFBE123C),
      dot2: Color(0xFFFFE4E6),
      themeColors: {
        'primary': '#BE123C',
        'secondary': '#E11D48',
        'accent': '#FB7185',
        'background': '#FFF1F2',
        'surface': '#FFFFFF',
        'text': {
          'primary': '#1E1B4B',
          'secondary': '#881337',
          'inverse': '#FFFFFF',
        },
      },
    ),
    ColorPreset(
      name: 'Mono',
      bg: Colors.white,
      aaColor: Color(0xFF09090B),
      dot1: Color(0xFF09090B),
      dot2: Color(0xFFE4E4E7),
      themeColors: {
        'primary': '#09090B',
        'secondary': '#52525B',
        'accent': '#27272A',
        'background': '#FFFFFF',
        'surface': '#F4F4F5',
        'text': {
          'primary': '#09090B',
          'secondary': '#71717A',
          'inverse': '#FFFFFF',
        },
      },
    ),
  ];

  // Previews use a similar font installed on the phone: the site's own web
  // fonts are not bundled with the app.
  final fontPresets = const [
    FontPreset(
      name: 'Serif',
      family: 'Playfair Display',
      aaStyle: TextStyle(
        fontFamily: 'Georgia',
        fontFamilyFallback: ['serif'],
        fontSize: 22,
        fontWeight: FontWeight.w700,
        color: Color(0xFF0F172A),
      ),
    ),
    FontPreset(
      name: 'Sans',
      family: 'Inter',
      aaStyle: TextStyle(
        fontFamily: 'Helvetica Neue',
        fontFamilyFallback: ['sans-serif'],
        fontSize: 22,
        fontWeight: FontWeight.w700,
        color: Color(0xFF0F172A),
      ),
    ),
    FontPreset(
      name: 'Editorial',
      family: 'Cinzel',
      aaStyle: TextStyle(
        fontFamily: 'Times New Roman',
        fontFamilyFallback: ['serif'],
        fontSize: 22,
        fontWeight: FontWeight.w900,
        letterSpacing: 1,
        color: Color(0xFF0F172A),
      ),
    ),
    FontPreset(
      name: 'Mono',
      family: 'Space Mono',
      aaStyle: TextStyle(
        fontFamily: 'Menlo',
        fontFamilyFallback: ['monospace'],
        fontSize: 20,
        fontWeight: FontWeight.w600,
        color: Color(0xFF0F172A),
      ),
    ),
    FontPreset(
      name: 'Warm',
      family: 'Merriweather',
      aaStyle: TextStyle(
        fontFamily: 'Palatino',
        fontFamilyFallback: ['serif'],
        fontSize: 21,
        fontWeight: FontWeight.w600,
        color: Color(0xFF0F172A),
      ),
    ),
    FontPreset(
      name: 'Display',
      family: 'Plus Jakarta Sans',
      aaStyle: TextStyle(
        fontFamily: 'Avenir Next',
        fontFamilyFallback: ['sans-serif'],
        fontSize: 22,
        fontWeight: FontWeight.w800,
        color: Color(0xFF0F172A),
      ),
    ),
  ];

  @override
  void onInit() {
    super.onInit();
    AdService.instance.preloadAll(adTag: 'editor');
    final args = Get.arguments as Map<String, dynamic>?;
    websiteId = args?['websiteId'] ?? '';
    justCreated = args?['justCreated'] == true;
    // Open in portrait (the way the phone is already held) so the editor
    // doesn't flip the screen on arrival. Landscape is opt-in via the rotate
    // button and remembered.
    SessionManager.editorPrefersLandscape().catchError((_) => false).then((
      prefersLandscape,
    ) {
      if (prefersLandscape && !isClosed) setLandscape();
    });
    _initWebView();
    if (websiteId.isNotEmpty) {
      loadWebsite();
    } else {
      _loadDefaultLumenCoffeeSite();
    }
  }

  static String get rendererUrl {
    const customUrl = String.fromEnvironment('RENDERER_URL');
    if (customUrl.isNotEmpty) return customUrl;
    const useLocal = bool.fromEnvironment(
      'USE_LOCAL_RENDERER',
      defaultValue: false,
    );
    if (useLocal) {
      final host = Platform.isAndroid ? '10.0.2.2' : '127.0.0.1';
      return 'http://$host:3000/?editor=true';
    }
    return 'https://www.ai-landing-page.xyz/?editor=true';
  }

  void _initWebView() {
    try {
      webViewController = WebViewController()
        ..setJavaScriptMode(JavaScriptMode.unrestricted)
        ..setBackgroundColor(Colors.white)
        ..addJavaScriptChannel(
          'AndroidBridge',
          onMessageReceived: (message) {
            try {
              final data = jsonDecode(message.message);
              final action = data['action'] ?? data['type'];
              if (action == 'EDITOR_READY' || action == 'RENDERER_READY') {
                syncDocumentToWebView();
              } else if (action == 'SELECT_ELEMENT') {
                final payload =
                    (data['payload'] ?? data) as Map<String, dynamic>;
                onElementSelected(payload);
              } else if (action == 'SELECT_SECTION' ||
                  action == 'SECTION_SELECTED') {
                final payload = data['payload'] as Map<String, dynamic>?;
                onSectionSelected(payload);
              } else if (action == 'OPEN_EDIT_TAB') {
                selectedTab.value = 1;
                isPanelOpen.value = true;
              } else if (action == 'FOCUS_AI_PROMPT') {
                final payload = data['payload'] as Map<String, dynamic>?;
                final ctx = payload?['context'] as String? ?? 'element';
                aiPromptPlaceholder.value = 'editor_ask_ai_element'.tr;
              } else if (action == 'MOVE_SECTION_UP') {
                final secId = data['payload']?['sectionId'] as String?;
                if (secId != null) moveSection(secId, 'up');
              } else if (action == 'MOVE_SECTION_DOWN') {
                final secId = data['payload']?['sectionId'] as String?;
                if (secId != null) moveSection(secId, 'down');
              } else if (action == 'DELETE_SECTION') {
                final secId = data['payload']?['sectionId'] as String?;
                if (secId != null) deleteSection(secId);
              }
            } catch (_) {}
          },
        )
        ..setNavigationDelegate(
          NavigationDelegate(
            onNavigationRequest: (NavigationRequest request) {
              if (request.url.contains('editor=true') ||
                  request.url.startsWith('about:blank')) {
                return NavigationDecision.navigate;
              }
              Clipboard.setData(ClipboardData(text: request.url));
              AppSnackbar.info(
                request.url,
                title: 'editor_site_link_copied'.tr,
              );
              return NavigationDecision.prevent;
            },
            onPageFinished: (url) {
              syncDocumentToWebView();
            },
          ),
        )
        ..loadRequest(Uri.parse(rendererUrl));
    } catch (_) {
      // In headless unit tests, WebViewPlatform is uninitialized
    }
  }

  Future<void> loadWebsite() async {
    isLoading.value = true;
    try {
      final res = await ApiClient.getWebsiteDetails(websiteId);
      final website = res['website'] as Map<String, dynamic>;
      final currentRev = website['current_revision'] as Map<String, dynamic>?;

      websiteName.value = website['name'] ?? 'Untitled site';
      isPublished.value = website['status'] == 'published';
      final sub = (website['subdomain'] ?? website['slug'] ?? '').toString();
      if (sub.isNotEmpty) {
        websiteSubdomain = sub;
      }
      revisionNumber.value =
          currentRev?['revision_number'] ?? (website['revision_number'] ?? 1);
      final rawDoc =
          (currentRev?['document'] as Map<String, dynamic>?) ??
          (website['document'] as Map<String, dynamic>?);
      document.value = rawDoc;
      // Highlight the palette the site actually uses; '' means a custom palette.
      selectedColorPreset.value = '';
      selectedColorPreset.value = getPaletteNameForDoc(rawDoc);

      _autoSelectInitialElement();
      syncDocumentToWebView();
      showWelcomeCard.value = justCreated && !isPublished.value;
    } catch (e) {
      AppSnackbar.error('Failed to load website: $e', title: 'common_error'.tr);
    } finally {
      isLoading.value = false;
    }
  }

  void _loadDefaultLumenCoffeeSite() {
    websiteName.value = 'Lumen Coffee';
    websiteSubdomain = 'lumen-coffee';
    document.value = {
      'id': 'lumen-coffee-default',
      'site': {
        'title': 'Lumen Coffee',
        'theme': {
          'colors': {
            'primary': '#B85028',
            'background': '#F8F4EE',
            'surface': '#FFFFFF',
            'text': '#1C1917',
          },
          'fonts': {'heading': 'Playfair Display', 'body': 'Inter'},
        },
      },
      'pages': [
        {
          'id': 'page-home',
          'title': 'Home',
          'slug': '/',
          'sections': [
            {
              'id': 'sec-hero-1',
              'component': 'hero',
              'order': 0,
              'props': {
                'badge': 'Roastery and café in Portland',
                'headline': 'Small-batch coffee, roasted every Friday',
                'subheadline':
                    'Single-origin beans from farms we visit, roasted in our shop and shipped same day.',
                'ctaText': 'Order beans',
              },
            },
          ],
        },
      ],
    };
    isLoading.value = false;
    _autoSelectInitialElement();
    syncDocumentToWebView();
  }

  @visibleForTesting
  void autoSelectInitialElement() => _autoSelectInitialElement();

  void _autoSelectInitialElement() {
    final doc = document.value;
    if (doc == null) return;
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null && sections.isNotEmpty) {
        // Start on the section the user sees first. This used to jump to
        // the products section while leaving the section type as "hero", so
        // the Edit tab showed a hero form bound to another section's text.
        final secId =
            _firstSectionId() ?? (sections[0] as Map)['id'] as String?;
        if (secId != null) {
          selectedSectionId.value = secId;
          _populateSectionInputs(secId);
        }
        aiPromptPlaceholder.value = 'editor_ask_ai_section'.tr;
      } else {
        selectedTab.value = 0;
        SessionManager.hasSeenEditorShowcase().then((seen) {
          if (seen) {
            isPanelOpen.value = true;
          }
        });
        aiPromptPlaceholder.value = 'editor_ask_ai_site'.tr;
      }
    }
  }

  void syncDocumentToWebView() {
    final doc = document.value;
    if (doc == null || webViewController == null) return;
    try {
      final docCopy = Map<String, dynamic>.from(doc);
      final siteMap = Map<String, dynamic>.from(docCopy['site'] as Map? ?? {});
      siteMap['subdomain'] = websiteSubdomain;
      siteMap['url'] = liveSiteUrl;
      docCopy['site'] = siteMap;
      final jsonLiteral = jsonEncode(jsonEncode(docCopy));
      webViewController!.runJavaScript(
        "if (window.updateDocument) { window.updateDocument($jsonLiteral); } try { window.postMessage(JSON.stringify({ type: 'UPDATE_DOCUMENT', document: JSON.parse($jsonLiteral) }), '*'); } catch(_) {}",
      );
    } catch (_) {}
  }

  void onElementSelected(Map<String, dynamic> payload) {
    final sectionId = payload['sectionId'] as String?;
    final elementKey = payload['elementKey'] as String? ?? 'headline';
    final elementName = payload['elementName'] as String? ?? 'Heading in Hero';
    final text = payload['text'] as String? ?? '';
    final size = payload['size'] as String? ?? 'Large';

    selectedSectionId.value = sectionId;
    selectedElementKey.value = elementKey;
    selectedElementContext.value = elementName;
    textController.text = _editableText(text);
    selectedElementSize.value = size;

    aiPromptPlaceholder.value = elementKey == 'headline'
        ? 'editor_ask_ai_heading'.tr
        : (elementKey == 'subheadline'
              ? 'editor_ask_ai_text'.tr
              : 'editor_ask_ai_element'.tr);
  }

  void onSectionSelected(Map<String, dynamic>? payload) {
    final sectionId = (payload?['sectionId'] ?? payload?['id']) as String?;
    if (sectionId == null) return;
    selectedSectionId.value = sectionId;
    _populateSectionInputs(sectionId);

    final comp = (payload?['component'] as String? ?? 'section').toLowerCase();
    aiPromptPlaceholder.value = 'editor_ask_ai_section'.tr;

    selectedTab.value = 1;
    isPanelOpen.value = true;
  }

  void _populateSectionInputs(String sectionId) {
    if (document.value == null) return;

    // Handle Header / Navigation layer
    if (sectionId == 'sec_navigation') {
      selectedSectionType.value = 'navigation';
      selectedElementContext.value = 'Navigation Bar';
      selectedSectionId.value = 'sec_navigation';
      final nav = Map<String, dynamic>.from(
        document.value!['navigation'] as Map? ?? {},
      );
      navLogoTextController.text =
          nav['logo']?['text']?.toString() ??
          document.value!['site']?['name']?.toString() ??
          '';
      navLogoSrcController.text = nav['logo']?['src']?.toString() ?? '';
      final fav = document.value!['site']?['favicon']?.toString() ?? '';
      faviconController.text = fav;
      faviconUrl.value = fav;
      final rawItems = nav['items'] as List? ?? [];
      navItems.assignAll(
        rawItems.map((e) => Map<String, dynamic>.from(e as Map)).toList(),
      );
      customProps.assignAll(nav);
      return;
    }

    final pages = document.value!['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            final compName = (sec['component'] as String? ?? 'hero')
                .toLowerCase();
            selectedSectionType.value = compName;
            final rawProps = sec['props'];
            final rawStyles = sec['styles'];
            final props = Map<String, dynamic>.from(
              rawProps is Map ? rawProps : const {},
            );
            final styles = Map<String, dynamic>.from(
              rawStyles is Map ? rawStyles : const {},
            );

            // Wix Layout & Styles
            selectedSectionBackground.value =
                styles['background']?.toString() ?? 'default';
            selectedSectionAlign.value =
                styles['textAlign']?.toString() ?? 'left';
            selectedSectionPadding.value =
                styles['padding']?.toString() ?? 'normal';
            selectedElementSize.value =
                props['headlineSize']?.toString() ?? 'Large';

            // Universal / Custom Properties
            customProps.assignAll(props);

            // 1. Populate CTA, links & Eyebrow Badges
            ctaTextController.text =
                props['ctaText']?.toString() ??
                props['buttonText']?.toString() ??
                '';
            ctaLinkController.text =
                props['ctaLink']?.toString() ??
                props['buttonLink']?.toString() ??
                '';
            secondaryCtaTextController.text =
                props['secondaryCtaText']?.toString() ?? '';
            secondaryCtaLinkController.text =
                props['secondaryCtaLink']?.toString() ?? '';
            badgeController.text = props['badge']?.toString() ?? '';

            // 2. Populate Testimonials items
            if (compName == 'testimonials' || compName == 'reviews') {
              final rawItems = props['items'] as List? ?? [];
              testimonialItems.assignAll(
                rawItems
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              testimonialItems.clear();
            }

            // 3. Populate Statistics items ("statics")
            if (compName == 'statistics' || compName == 'metrics') {
              final rawItems =
                  (props['metrics'] as List?) ??
                  (props['items'] as List?) ??
                  [];
              statItems.assignAll(
                rawItems
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              statItems.clear();
            }

            // 4. Populate Features & Icons items
            if (compName == 'features' || compName == 'benefits') {
              final rawItems = props['items'] as List? ?? [];
              featureItems.assignAll(
                rawItems
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              featureItems.clear();
            }

            // 5. Populate Products & Pricing
            if (compName == 'products' ||
                compName == 'pricing' ||
                compName == 'store' ||
                compName == 'product_grid' ||
                compName == 'pricing_grid') {
              final rawItems =
                  (props['items'] as List?) ??
                  (props['products'] as List?) ??
                  (props['plans'] as List?) ??
                  [];
              productItems.assignAll(
                rawItems
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              productItems.clear();
            }

            // 6. Populate FAQ
            if (compName == 'faq') {
              final rawItems = props['items'] as List? ?? [];
              faqItems.assignAll(
                rawItems
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              faqItems.clear();
            }

            // 7. Populate Contact & Visit
            contactEmailController.text = props['email']?.toString() ?? '';
            contactPhoneController.text = props['phone']?.toString() ?? '';
            contactAddressController.text = props['address']?.toString() ?? '';
            contactHoursController.text = props['hours']?.toString() ?? '';

            // 8. Populate Gallery
            if (compName == 'gallery') {
              final rawImgs =
                  props['images'] as List? ?? props['items'] as List? ?? [];
              galleryImages.assignAll(
                rawImgs
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              galleryImages.clear();
            }

            // 9. Populate Footer
            if (compName == 'footer' || sectionId == 'sec_footer') {
              footerCopyrightController.text =
                  props['copyright']?.toString() ?? '';
              final rawLinks = props['links'] as List? ?? [];
              footerLinks.assignAll(
                rawLinks
                    .map((e) => Map<String, dynamic>.from(e as Map))
                    .toList(),
              );
            } else {
              footerLinks.clear();
            }

            if (compName == 'image') {
              selectedElementContext.value = 'Image';
              selectedImageProps.value = props;
              selectedImageFit.value = props['fit']?.toString() ?? 'crop';
              altTextController.text = props['alt']?.toString() ?? '';
            } else if (compName == 'products' ||
                compName == 'store' ||
                compName == 'product_grid') {
              selectedElementContext.value = 'Products';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? 'Products',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'pricing' || compName == 'pricing_grid') {
              selectedElementContext.value = 'Pricing Plans';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? 'Pricing',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'features' || compName == 'benefits') {
              selectedElementContext.value = 'Features';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? 'Features',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'faq') {
              selectedElementContext.value = 'FAQ';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ??
                    props['title'] ??
                    'Frequently Asked Questions',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'contact' || compName == 'visit') {
              selectedElementContext.value = 'Contact Info';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? 'Contact Us',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'testimonials' || compName == 'reviews') {
              selectedElementContext.value = 'Testimonials';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? 'Testimonials',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedImageProps.clear();
            } else if (compName == 'story' || compName == 'about') {
              final comp = compName.capitalizeFirst ?? 'Section';
              selectedElementContext.value = '$comp Section';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? '',
              );
              subheadlineController.text = _editableText(
                props['description'] ?? props['subheadline'] ?? '',
              );
              selectedElementSize.value = props['headlineSize'] ?? 'Large';

              final img = props['image'];
              if (img is Map) {
                selectedImageProps.value = {
                  'url': img['src'] ?? '',
                  'filename': img['filename'] ?? 'story-image.jpg',
                  'alt': img['alt'] ?? '',
                  'fit': 'crop',
                };
                altTextController.text = img['alt']?.toString() ?? '';
              } else {
                selectedImageProps.clear();
              }
            } else if (compName == 'gallery') {
              selectedElementContext.value = 'Gallery Section';
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['title'] ?? props['headline'] ?? '',
              );
              subheadlineController.text = _editableText(
                props['subtitle'] ?? props['subheadline'] ?? '',
              );
              selectedElementSize.value = props['headlineSize'] ?? 'Large';

              final items = props['items'] as List?;
              if (items != null && items.isNotEmpty && items[0] is Map) {
                selectedImageProps.value = {
                  'url': items[0]['src'] ?? '',
                  'filename': items[0]['caption'] ?? 'gallery-item.jpg',
                  'alt': items[0]['alt'] ?? '',
                  'fit': 'crop',
                };
                altTextController.text = items[0]['alt']?.toString() ?? '';
              } else {
                selectedImageProps.clear();
              }
            } else {
              final comp = compName.capitalizeFirst ?? 'Section';
              selectedElementContext.value = comp;
              selectedElementKey.value = 'headline';
              textController.text = _editableText(
                props['headline'] ?? props['title'] ?? '',
              );
              subheadlineController.text = _editableText(
                props['subheadline'] ??
                    props['subtitle'] ??
                    props['description'] ??
                    '',
              );
              selectedElementSize.value = props['headlineSize'] ?? 'Large';

              final img = props['image'];
              if (img is Map) {
                selectedImageProps.value = {
                  'url': img['src'] ?? '',
                  'filename': img['filename'] ?? '$compName-image.jpg',
                  'alt': img['alt'] ?? '',
                  'fit': 'crop',
                };
                altTextController.text = img['alt']?.toString() ?? '';
              } else {
                selectedImageProps.clear();
              }
            }
            return;
          }
        }
      }
    }
  }

  void _pushUndoState() {
    _lastTypingKey = null;
    if (document.value != null) {
      undoStack.add(
        jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>,
      );
      redoStack.clear();
    }
  }

  /// Stored copy may encode line breaks as <br>; edit fields show real newlines.
  static String _editableText(dynamic value) => (value?.toString() ?? '')
      .replaceAll(RegExp(r'<br\s*/?>', caseSensitive: false), '\n');

  String? _lastTypingKey;
  DateTime _lastTypingAt = DateTime.fromMillisecondsSinceEpoch(0);

  /// Typing produces one onChanged per keystroke. Snapshot only at the start of a
  /// burst (new field, or a pause of 1.5s) so one undo reverts one edit.
  void _pushUndoStateForTyping(String fieldKey) {
    final now = DateTime.now();
    final isNewBurst =
        _lastTypingKey != fieldKey ||
        now.difference(_lastTypingAt) > const Duration(milliseconds: 1500);
    if (isNewBurst) {
      _pushUndoState();
    }
    _lastTypingKey = fieldKey;
    _lastTypingAt = now;
  }

  /// After undo/redo, text fields must show the restored document, not stale input.
  void _refreshInputsAfterHistoryChange() {
    _lastTypingKey = null;
    final sectionId = selectedSectionId.value;
    if (sectionId == null) return;
    if (sectionId == 'sec_navigation' || sectionId == 'sec_footer') {
      _populateSectionInputs(sectionId);
      return;
    }
    final pages = document.value?['pages'] as List?;
    final sections = (pages != null && pages.isNotEmpty)
        ? (pages[0]['sections'] as List? ?? const [])
        : const [];
    final stillThere = sections.any((s) => s is Map && s['id'] == sectionId);
    if (stillThere) {
      _populateSectionInputs(sectionId);
      return;
    }
    // Undoing an "add" (or redoing a delete) removed the section being
    // edited: show the section list instead of a form for nothing.
    selectedSectionId.value = null;
    selectedSectionType.value = '';
    selectedImageProps.clear();
    if (isPanelOpen.value && selectedTab.value == 1) {
      selectedTab.value = sections.isEmpty ? 0 : 2;
    }
  }

  void undo() {
    if (undoStack.isEmpty || document.value == null) return;
    redoStack.add(
      jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>,
    );
    final prev = undoStack.removeLast();
    document.value = prev;
    syncDocumentToWebView();
    _refreshInputsAfterHistoryChange();
    _saveCurrentDocument();
  }

  void redo() {
    if (redoStack.isEmpty || document.value == null) return;
    undoStack.add(
      jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>,
    );
    final next = redoStack.removeLast();
    document.value = next;
    syncDocumentToWebView();
    _refreshInputsAfterHistoryChange();
    _saveCurrentDocument();
  }

  // --- Ask AI & Before/After Review Flow (Images 3 & 4) ---

  void openAskAiSheet({String? initialPrompt, bool directToReview = false}) {
    if (initialPrompt != null && initialPrompt.isNotEmpty) {
      aiCustomPromptController.text = initialPrompt;
    }
    if (directToReview) {
      aiReviewStep.value = 'review';
    } else {
      aiReviewStep.value = 'prompt';
    }
    isAiReviewActive.value = true;
    try {
      if (Get.context != null) {
        Get.bottomSheet(
          AskAiReviewSheet(controller: this),
          isScrollControlled: true,
          backgroundColor: Colors.transparent,
          enableDrag: true,
        );
      }
    } catch (_) {}
  }

  /// The last instruction sent to the AI, so "try another version" can re-ask.
  String _lastAiInstruction = '';

  Future<void> submitAiPrompt([String? instruction]) async {
    final text =
        (instruction ??
                (aiCustomPromptController.text.trim().isNotEmpty
                    ? aiCustomPromptController.text.trim()
                    : aiPromptController.text.trim()))
            .trim();
    if (document.value == null || isAiEditing.value) return;

    // Snapshot current document & palette as the "Before" baseline
    stashedOriginalDoc.value =
        jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>;
    stashedOriginalPalette.value = selectedColorPreset.value;
    _lastAiInstruction = text;
    await _requestAiProposal();
  }

  Future<void> _requestAiProposal() async {
    final original = stashedOriginalDoc.value;
    if (original == null) return;
    isAiEditing.value = true;
    // Photos stored inline (base64) can be megabytes; the AI gets short
    // tokens instead and they are put back in its proposal.
    final inlineImages = <String, String>{};

    try {
      // No website id: the server only proposes, and nothing is saved until
      // the user applies the change.
      final res = await ApiClient.aiEdit(
        instruction: _lastAiInstruction.isEmpty
            ? 'Improve visual appeal and modernize styling'
            : _lastAiInstruction,
        targetSectionId: aiReviewScope.value == 'Entire website'
            ? null
            : selectedSectionId.value,
        document: swapInlineImages(original, inlineImages),
      ).timeout(const Duration(seconds: 70));

      final website = res['website'] as Map<String, dynamic>?;
      final rawDoc =
          (res['document'] as Map<String, dynamic>?) ??
          (website?['document'] as Map<String, dynamic>?);
      final proposedDoc = rawDoc == null
          ? null
          : restoreEmptyMaps(
                  restoreInlineImages(rawDoc, inlineImages),
                  original,
                )
                as Map<String, dynamic>;

      if (proposedDoc == null ||
          jsonEncode(proposedDoc) == jsonEncode(original)) {
        AppSnackbar.info('editor_ai_no_change'.tr);
        return;
      }

      stashedAiProposedDoc.value = proposedDoc;
      aiChangeDiffs.value = _computeDocumentDiffs(original, proposedDoc);
      aiReviewMode.value = 'After';
      aiReviewStep.value = 'review';

      // Live update canvas to the proposed "After" state
      document.value =
          jsonDecode(jsonEncode(proposedDoc)) as Map<String, dynamic>;
      selectedColorPreset.value = getPaletteNameForDoc(proposedDoc);
      syncDocumentToWebView();

      aiPromptController.clear();

      // Open review sheet if not already open
      if (!(Get.isBottomSheetOpen ?? false)) {
        openAskAiSheet(directToReview: true);
      }
    } catch (e) {
      if (ApiClient.isSubscriptionLimitError(e)) {
        SubscriptionView.open();
        return;
      }
      debugPrint('AI edit error: $e');
      AppSnackbar.error('editor_ai_unavailable'.tr);
    } finally {
      isAiEditing.value = false;
    }
  }

  /// Copy of [doc] with every long `data:` URI replaced by a token; the
  /// originals are recorded in [stash].
  static dynamic swapInlineImages(dynamic doc, Map<String, String> stash) {
    if (doc is String && doc.startsWith('data:') && doc.length > 200) {
      final token = 'inline-image-${stash.length}';
      stash[token] = doc;
      return token;
    }
    if (doc is Map) {
      return <String, dynamic>{
        for (final e in doc.entries)
          '${e.key}': swapInlineImages(e.value, stash),
      };
    }
    if (doc is List) return [for (final v in doc) swapInlineImages(v, stash)];
    return doc;
  }

  static dynamic restoreInlineImages(dynamic doc, Map<String, String> stash) {
    if (stash.isEmpty) return doc;
    if (doc is String) return stash[doc] ?? doc;
    if (doc is Map) {
      return <String, dynamic>{
        for (final e in doc.entries)
          '${e.key}': restoreInlineImages(e.value, stash),
      };
    }
    if (doc is List)
      return [for (final v in doc) restoreInlineImages(v, stash)];
    return doc;
  }

  /// The server is PHP, where an empty JSON object comes back as `[]`. Where
  /// the document had a map (section styles, props, ...), keep it a map so
  /// the editor's `Map` reads don't fail on the AI's proposal.
  static dynamic restoreEmptyMaps(dynamic proposed, dynamic original) {
    if (proposed is List && proposed.isEmpty && original is Map) {
      return <String, dynamic>{};
    }
    if (proposed is Map) {
      final out = <String, dynamic>{};
      proposed.forEach((key, value) {
        final before = original is Map ? original[key] : null;
        if (value is List &&
            value.isEmpty &&
            (before is Map ||
                const {'styles', 'props', 'settings'}.contains(key))) {
          out['$key'] = <String, dynamic>{};
        } else {
          out['$key'] = restoreEmptyMaps(value, before);
        }
      });
      return out;
    }
    if (proposed is List) {
      if (original is List) {
        // Sections and items are matched by id when they have one.
        final byId = <dynamic, dynamic>{
          for (final o in original)
            if (o is Map && o['id'] != null) o['id']: o,
        };
        return [
          for (var i = 0; i < proposed.length; i++)
            restoreEmptyMaps(
              proposed[i],
              proposed[i] is Map && byId.containsKey(proposed[i]['id'])
                  ? byId[proposed[i]['id']]
                  : (i < original.length ? original[i] : null),
            ),
        ];
      }
      return [for (final v in proposed) restoreEmptyMaps(v, null)];
    }
    return proposed;
  }

  void toggleAiReviewMode(String mode) {
    aiReviewMode.value = mode;
    if (mode == 'Before') {
      if (stashedOriginalDoc.value != null) {
        document.value =
            jsonDecode(jsonEncode(stashedOriginalDoc.value!))
                as Map<String, dynamic>;
        selectedColorPreset.value = stashedOriginalPalette.value;
        syncDocumentToWebView();
      }
    } else {
      if (stashedAiProposedDoc.value != null) {
        document.value =
            jsonDecode(jsonEncode(stashedAiProposedDoc.value!))
                as Map<String, dynamic>;
        selectedColorPreset.value = getPaletteNameForDoc(
          stashedAiProposedDoc.value!,
        );
        syncDocumentToWebView();
      }
    }
  }

  Future<void> tryAnotherAiVersion() async {
    if (stashedOriginalDoc.value == null || isAiEditing.value) return;
    aiVariationIndex.value++;
    await _requestAiProposal();
  }

  void discardAiProposal() {
    if (stashedOriginalDoc.value != null) {
      document.value =
          jsonDecode(jsonEncode(stashedOriginalDoc.value!))
              as Map<String, dynamic>;
      selectedColorPreset.value = stashedOriginalPalette.value;
      syncDocumentToWebView();
    }
    stashedOriginalDoc.value = null;
    stashedAiProposedDoc.value = null;
    isAiReviewActive.value = false;
    try {
      if (Get.isBottomSheetOpen ?? false) {
        Get.back();
      }
    } catch (_) {}
    AppSnackbar.info(
      'editor_kept_previous'.tr,
      title: 'editor_discarded_changes_title'.tr,
    );
  }

  void applyAiProposal() {
    if (stashedAiProposedDoc.value != null) {
      _pushUndoState();
      document.value =
          jsonDecode(jsonEncode(stashedAiProposedDoc.value!))
              as Map<String, dynamic>;
      selectedColorPreset.value = getPaletteNameForDoc(
        stashedAiProposedDoc.value!,
      );
      syncDocumentToWebView();
      _saveCurrentDocument();
    }
    stashedOriginalDoc.value = null;
    stashedAiProposedDoc.value = null;
    isAiReviewActive.value = false;
    try {
      if (Get.isBottomSheetOpen ?? false) {
        Get.back();
      }
    } catch (_) {}
    AppSnackbar.success(
      'editor_saved_ai_version'.tr,
      title: 'editor_saved_changes_title'.tr,
    );
    try {
      final doc = document.value;
      final siteName = doc != null
          ? (doc['site']?['name']?.toString() ?? 'Your website')
          : 'Your website';
      NotificationService.instance.showAiModificationNotification(
        siteName: siteName,
        summary: 'Changes applied to canvas',
      );
    } catch (_) {}
    AdService.instance.showInterstitialAd(adTag: 'ai_proposal_applied');
  }

  String getPaletteNameForDoc(Map<String, dynamic>? doc) {
    if (doc == null) return selectedColorPreset.value;
    final site = doc['site'] as Map?;
    final theme = site?['theme'] as Map?;
    final colors = theme?['colors'] as Map?;
    final bg = colors?['background']?.toString();
    final primary = colors?['primary']?.toString();
    if (bg != null) {
      for (final preset in colorPresets) {
        if (preset.themeColors['background']?.toLowerCase() ==
            bg.toLowerCase()) {
          return preset.name;
        }
      }
      final l = bg.toLowerCase();
      if (l.contains('fff1f2') ||
          l.contains('fdf2f8') ||
          l.contains('ff69b4') ||
          l.contains('ffc0cb') ||
          l.contains('fce7f3')) {
        return 'Blush';
      }
      if (l.contains('f0fdf4') ||
          l.contains('dcfce7') ||
          l.contains('15803d')) {
        return 'Matcha';
      }
      if (l.contains('f0f9ff') ||
          l.contains('f0f7ff') ||
          l.contains('e0f2fe') ||
          l.contains('0284c7')) {
        return 'Riviera';
      }
      if (l.contains('1c1917') || l.contains('292524')) {
        return 'Espresso';
      }
      if (l.contains('faf6f0') || l.contains('efe8de')) {
        return 'Crema';
      }
    }
    if (primary != null) {
      final p = primary.toLowerCase();
      if (p.contains('db2777') ||
          p.contains('be123c') ||
          p.contains('e11d48') ||
          p.contains('f472b6')) {
        return 'Blush';
      }
      if (p.contains('15803d') ||
          p.contains('16a34a') ||
          p.contains('22c55e')) {
        return 'Matcha';
      }
      if (p.contains('2563eb') || p.contains('0284c7')) {
        return 'Riviera';
      }
      if (p.contains('d97706') || p.contains('ea580c')) {
        return 'Espresso';
      }
    }
    return selectedColorPreset.value;
  }

  String getHeroHeadlineForDoc(Map<String, dynamic>? doc) {
    if (doc == null) return '';
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['component'] == 'hero') {
            final props = sec['props'] as Map<String, dynamic>?;
            return props?['headline'] ?? props?['title'] ?? '';
          }
        }
      }
    }
    return '';
  }

  String getHeroSubheadlineForDoc(Map<String, dynamic>? doc) {
    if (doc == null) return '';
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['component'] == 'hero') {
            final props = sec['props'] as Map<String, dynamic>?;
            return props?['subheadline'] ??
                props?['subtitle'] ??
                props?['description'] ??
                '';
          }
        }
      }
    }
    return '';
  }

  String getHeroCtaForDoc(Map<String, dynamic>? doc) {
    if (doc == null) return '';
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['component'] == 'hero') {
            final props = sec['props'] as Map<String, dynamic>?;
            return props?['ctaText'] ?? props?['buttonText'] ?? '';
          }
        }
      }
    }
    return '';
  }

  List<Map<String, String>> _computeDocumentDiffs(
    Map<String, dynamic> beforeDoc,
    Map<String, dynamic> afterDoc,
  ) {
    final diffs = <Map<String, String>>[];

    // 1. Palette diff
    final oldPalette = getPaletteNameForDoc(beforeDoc);
    final newPalette = getPaletteNameForDoc(afterDoc);
    if (oldPalette != newPalette) {
      diffs.add({'type': 'Palette', 'old': oldPalette, 'new': newPalette});
    }

    // 2. Headline diff
    final oldHeadline = getHeroHeadlineForDoc(beforeDoc);
    final newHeadline = getHeroHeadlineForDoc(afterDoc);
    if (oldHeadline.isNotEmpty &&
        newHeadline.isNotEmpty &&
        oldHeadline != newHeadline) {
      diffs.add({'type': 'Headline', 'old': oldHeadline, 'new': newHeadline});
    }

    // 3. Subheadline diff
    final oldSub = getHeroSubheadlineForDoc(beforeDoc);
    final newSub = getHeroSubheadlineForDoc(afterDoc);
    if (oldSub.isNotEmpty && newSub.isNotEmpty && oldSub != newSub) {
      diffs.add({'type': 'Description', 'old': oldSub, 'new': newSub});
    }

    // 4. CTA button diff
    final oldCta = getHeroCtaForDoc(beforeDoc);
    final newCta = getHeroCtaForDoc(afterDoc);
    if (oldCta.isNotEmpty && newCta.isNotEmpty && oldCta != newCta) {
      diffs.add({'type': 'Button', 'old': oldCta, 'new': newCta});
    }

    // 5. Section changes (added / removed)
    final oldSections =
        (beforeDoc['pages'] as List?)?[0]?['sections'] as List? ?? [];
    final newSections =
        (afterDoc['pages'] as List?)?[0]?['sections'] as List? ?? [];
    if (newSections.length > oldSections.length) {
      final added = newSections
          .where((ns) => !oldSections.any((os) => os['id'] == ns['id']))
          .toList();
      final names = added
          .map((s) => s['component']?.toString() ?? 'section')
          .join(', ');
      diffs.add({
        'type': 'Added Section',
        'old': '${oldSections.length} sections',
        'new': '+ $names (${newSections.length} total)',
      });
    } else if (newSections.length < oldSections.length) {
      final removed = oldSections
          .where((os) => !newSections.any((ns) => ns['id'] == os['id']))
          .toList();
      final names = removed
          .map((s) => s['component']?.toString() ?? 'section')
          .join(', ');
      diffs.add({
        'type': 'Removed Section',
        'old': '- $names (${oldSections.length} total)',
        'new': '${newSections.length} sections',
      });
    }

    // Fallback: If no diff detected, ensure changes are clearly described
    if (diffs.isEmpty) {
      final oldP = getPaletteNameForDoc(beforeDoc);
      final newP = getPaletteNameForDoc(afterDoc);
      if (oldP != newP) {
        diffs.add({'type': 'Palette', 'old': oldP, 'new': newP});
      } else {
        diffs.add({
          'type': 'Content',
          'old': 'Current version',
          'new': 'AI refined layout & styling',
        });
      }
    }

    return diffs;
  }

  void addSection(String type) {
    if (document.value == null) return;
    _pushUndoState();

    final ts = DateTime.now().millisecondsSinceEpoch;
    final sectionId = 'sec_${type}_$ts';

    // Neutral, translated placeholder copy: the editor is used for every
    // kind of business, so new sections must not arrive with one shop's
    // text. Photos come from the site itself where it has any.
    final photos = _sitePhotos();
    String photo(int i) => photos.isNotEmpty
        ? photos[i % photos.length]
        : _fallbackPhotos[i % _fallbackPhotos.length];
    Map<String, dynamic> item(int i) => {
      'name': 'ph_item_name'.trParams({'n': '${i + 1}'}),
      'price': '',
      'description': 'ph_item_desc'.tr,
      'image': photo(i),
    };

    Map<String, dynamic> newSec;
    switch (type.toLowerCase()) {
      case 'hero':
        newSec = {
          'id': sectionId,
          'component': 'hero',
          'variant': 'split_image',
          'props': {
            'headline': 'ph_hero_headline'.tr,
            'subheadline': 'ph_hero_sub'.tr,
            'ctaText': 'ph_cta_button'.tr,
            'ctaLink': '#contact',
            'image': {'src': photo(0), 'alt': ''},
          },
          'styles': {'background': 'default'},
        };
        break;

      case 'products':
        newSec = {
          'id': sectionId,
          'component': 'products',
          'variant': 'grid_3col',
          'props': {
            'title': 'ph_products_title'.tr,
            'subtitle': 'ph_products_sub'.tr,
            'items': [item(0), item(1), item(2)],
          },
          'styles': {'background': 'surface'},
        };
        break;

      case 'story':
        newSec = {
          'id': sectionId,
          'component': 'story',
          'variant': 'split_image',
          'props': {
            'headline': 'ph_story_headline'.tr,
            'description': 'ph_story_body'.tr,
            'image': {'src': photo(1), 'alt': ''},
          },
          'styles': {'background': 'default'},
        };
        break;

      case 'gallery':
        newSec = {
          'id': sectionId,
          'component': 'gallery',
          'props': {
            'title': 'ph_gallery_title'.tr,
            'subtitle': 'ph_gallery_sub'.tr,
            'items': [
              for (var i = 0; i < 3; i++) {'src': photo(i), 'caption': ''},
            ],
          },
          'styles': {'background': 'surface'},
        };
        break;

      case 'text':
        newSec = {
          'id': sectionId,
          'component': 'text',
          'props': {
            'headline': 'ph_text_headline'.tr,
            'subheadline': 'ph_text_sub'.tr,
          },
          'styles': {'background': 'default'},
        };
        break;

      case 'visit':
        newSec = {
          'id': sectionId,
          'component': 'visit',
          'props': {
            'title': 'ph_visit_title'.tr,
            // Left empty (hidden on the page) until the owner fills them in.
            'address': '',
            'phone': '',
            'email': '',
            'hours': '',
          },
          'styles': {'background': 'surface'},
        };
        break;

      case 'image':
        openAddImageView();
        return;

      case 'cta':
      case 'call to action':
      default:
        newSec = {
          'id': sectionId,
          'component': 'cta',
          'variant': 'centered',
          'props': {
            'headline': 'ph_cta_headline'.tr,
            'description': 'ph_cta_desc'.tr,
            'buttonText': 'ph_cta_button'.tr,
            'buttonLink': '#contact',
          },
          'styles': {'background': 'accent'},
        };
        break;
    }
    newSec['order'] = 0;

    final docCopy =
        jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List? ?? [];
    if (pages.isEmpty) {
      docCopy['pages'] = [
        {
          'id': 'page_home',
          'slug': '/',
          'title': 'Home',
          'sections': [newSec],
        },
      ];
    } else {
      final currentSections = (pages[0]['sections'] as List? ?? []);
      newSec['order'] = currentSections.length;
      currentSections.add(newSec);
      pages[0]['sections'] = currentSections;
    }

    document.value = docCopy;
    syncDocumentToWebView();
    // selectSection fills the Edit form for the new section's type, opens
    // the Edit tab and scrolls the canvas to it.
    selectSection(sectionId);
    _scrollCanvasToSection(sectionId);

    _saveCurrentDocument();
  }

  static const _fallbackPhotos = [
    'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1497215728101-856f4ea42174?auto=format&fit=crop&w=1200&q=80',
  ];

  /// Photo URLs already used on the site, so new sections match it.
  List<String> _sitePhotos() {
    final found = <String>{};
    void visit(dynamic node) {
      if (found.length >= 6) return;
      if (node is Map) {
        for (final key in const ['src', 'image', 'imageSrc', 'url']) {
          final v = node[key];
          if (v is String && v.startsWith('http') && !v.endsWith('.svg')) {
            found.add(v);
          }
        }
        node.values.forEach(visit);
      } else if (node is List) {
        node.forEach(visit);
      }
    }

    visit(document.value?['pages']);
    return found.toList();
  }

  void _showSnackbar(
    String title,
    String message, {
    Color? backgroundColor,
    Color? colorText,
    Duration? duration,
  }) {
    AppSnackbar.show(
      message,
      title: title,
      duration: duration ?? const Duration(seconds: 2),
    );
  }

  void openAddImageView({bool isReplacing = false}) {
    isReplacingImageMode.value = isReplacing;
    isAddingImageSubView.value = true;
    if (!isReplacing) {
      selectedTab.value = 0; // Go to Add tab when adding new section
    }
    isPanelOpen.value = true;
  }

  void openReplaceImageView() {
    openAddImageView(isReplacing: true);
  }

  void closeAddImageView() {
    isAddingImageSubView.value = false;
    isReplacingImageMode.value = false;
  }

  void selectUploadImage(String id) {
    selectedUploadImageId.value = id;
  }

  void applyImageToCurrentSection(UploadedImage chosen) {
    if (document.value == null) return;
    _pushUndoState();

    final doc = jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>;
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = (pages[0]['sections'] as List? ?? [])
          .cast<Map<String, dynamic>>();

      // Determine target section
      String targetId = '';
      if (selectedSectionId.value != null &&
          selectedSectionId.value!.isNotEmpty) {
        final currentSec = sections.firstWhereOrNull(
          (s) => s['id'] == selectedSectionId.value,
        );
        if (currentSec != null) {
          targetId = currentSec['id'] as String;
        }
      }
      if (targetId.isEmpty) {
        final imgSec = sections.firstWhereOrNull(
          (s) => s['component'] == 'image',
        );
        if (imgSec != null) {
          targetId = imgSec['id'] as String;
        } else if (sections.isNotEmpty) {
          targetId = sections.first['id'] as String;
        }
      }
      if (targetId.isNotEmpty) {
        selectedSectionId.value = targetId;
      }

      for (final sec in sections) {
        if (sec['id'] == targetId) {
          sec['props'] ??= <String, dynamic>{};
          final comp = (sec['component'] as String? ?? '').toLowerCase();

          if (comp == 'image') {
            sec['props']['url'] = chosen.url;
            sec['props']['src'] = chosen.url;
            sec['props']['filename'] = chosen.filename;
            sec['props']['alt'] = chosen.alt.isNotEmpty
                ? chosen.alt
                : 'Website visual';
            selectedSectionType.value = 'image';
            selectedImageProps.value = Map<String, dynamic>.from(
              sec['props'] as Map,
            );
            altTextController.text = sec['props']['alt'] ?? '';
          } else if (comp == 'story' || comp == 'about' || comp == 'hero') {
            sec['props']['image'] = {
              'src': chosen.url,
              'alt': chosen.alt.isNotEmpty ? chosen.alt : 'Website visual',
              'filename': chosen.filename,
            };
            if (comp == 'hero' && sec['variant'] == 'minimal') {
              sec['variant'] = 'split_image';
            }
            selectedImageProps.value = {
              'url': chosen.url,
              'filename': chosen.filename,
              'alt': chosen.alt,
              'fit': 'crop',
            };
            altTextController.text = chosen.alt;
          } else if (comp == 'gallery') {
            final items = (sec['props']['items'] as List? ?? [])
                .cast<Map<String, dynamic>>();
            if (items.isNotEmpty) {
              items[0]['src'] = chosen.url;
              items[0]['caption'] = chosen.filename;
              items[0]['alt'] = chosen.alt;
            } else {
              items.add({
                'src': chosen.url,
                'caption': chosen.filename,
                'alt': chosen.alt,
              });
            }
            sec['props']['items'] = items;
            selectedImageProps.value = {
              'url': chosen.url,
              'filename': chosen.filename,
              'alt': chosen.alt,
              'fit': 'crop',
            };
            altTextController.text = chosen.alt;
          } else {
            sec['props']['url'] = chosen.url;
            sec['props']['src'] = chosen.url;
            sec['props']['filename'] = chosen.filename;
            selectedImageProps.value = {
              'url': chosen.url,
              'filename': chosen.filename,
              'alt': chosen.alt,
              'fit': 'crop',
            };
            altTextController.text = chosen.alt;
          }
          break;
        }
      }
      pages[0]['sections'] = sections;
      doc['pages'] = pages;
    }

    document.value = doc;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  Future<void> uploadImageFromDevice({bool applyImmediately = false}) async {
    if (uploadedImages.length >= maxImageUploadLimit) {
      _showSnackbar(
        'common_error'.tr,
        'editor_upload_limit'.trParams({'max': '$maxImageUploadLimit'}),
        backgroundColor: const Color(0xFFEF4444),
        colorText: Colors.white,
      );
      return;
    }

    // In unit testing environment without native platform channels:
    if (Platform.environment.containsKey('FLUTTER_TEST')) {
      _fallbackSampleUpload(applyImmediately: applyImmediately);
      return;
    }

    try {
      final picker = ImagePicker();
      final XFile? pickedFile = await picker.pickImage(
        source: ImageSource.gallery,
        maxWidth: 1600,
        maxHeight: 1600,
        imageQuality: 85,
      );

      if (pickedFile == null) return; // user cancelled

      final bytes = await pickedFile.readAsBytes();
      final name = pickedFile.name.isNotEmpty
          ? pickedFile.name
          : 'upload_${DateTime.now().millisecondsSinceEpoch}.jpg';
      final ext = name.split('.').last.toLowerCase();
      final mime = ext == 'png'
          ? 'image/png'
          : (ext == 'webp' ? 'image/webp' : 'image/jpeg');
      final base64Data = base64Encode(bytes);
      final dataUrl = 'data:$mime;base64,$base64Data';
      final newId = 'img_${DateTime.now().millisecondsSinceEpoch}';

      // Store the file on the server so the site document keeps a short,
      // hosted URL instead of a multi-megabyte base64 string.
      isUploadingImage.value = true;
      String? hostedUrl;
      try {
        final res = await ApiClient.uploadMediaAsset(
          url: dataUrl,
          filename: name,
          mimeType: mime,
          fileSize: bytes.length,
          websiteId: websiteId.isNotEmpty ? websiteId : null,
        );
        final asset = res?['asset'];
        final url = asset is Map ? asset['url'] : null;
        if (url is String && url.startsWith('http')) hostedUrl = url;
      } catch (e) {
        debugPrint('uploadMediaAsset error: $e');
      } finally {
        isUploadingImage.value = false;
      }
      if (hostedUrl == null) {
        _showSnackbar(
          'common_error'.tr,
          'editor_image_upload_failed'.tr,
          backgroundColor: const Color(0xFFEF4444),
          colorText: Colors.white,
        );
        return;
      }

      final newUploaded = UploadedImage(
        id: newId,
        filename: name,
        dimensions: 'Original ratio',
        url: hostedUrl,
        alt: name
            .replaceAll(RegExp(r'\.[^.]+$'), '')
            .replaceAll('-', ' ')
            .replaceAll('_', ' '),
      );

      uploadedImages.insert(0, newUploaded);
      selectedUploadImageId.value = newId;

      if (applyImmediately || isReplacingImageMode.value) {
        applyImageToCurrentSection(newUploaded);
        if (isReplacingImageMode.value) {
          closeAddImageView();
          selectedTab.value = 1;
        }
      } else {
        _showSnackbar(
          'editor_image_uploaded'.tr,
          '${uploadedImages.length}/$maxImageUploadLimit',
          backgroundColor: Colors.white.withValues(alpha: 0.95),
        );
      }
    } catch (e) {
      debugPrint('uploadImageFromDevice error: $e');
      isUploadingImage.value = false;
      _showSnackbar(
        'common_error'.tr,
        'editor_image_upload_failed'.tr,
        backgroundColor: const Color(0xFFEF4444),
        colorText: Colors.white,
      );
    }
  }

  void _fallbackSampleUpload({bool applyImmediately = false}) {
    final newIndex = uploadedImages.length + 1;
    final samplePhotos = [
      {
        'filename': 'cafe-patio.jpg',
        'dimensions': '1600 × 1200',
        'url':
            'https://images.unsplash.com/photo-1501339847302-ac426a4a7cbb?auto=format&fit=crop&w=1200&q=80',
        'alt': 'Cozy outdoor cafe patio seating',
      },
      {
        'filename': 'roaster-beans.jpg',
        'dimensions': '1200 × 1200',
        'url':
            'https://images.unsplash.com/photo-1442512595331-e89e73853f31?auto=format&fit=crop&w=1200&q=80',
        'alt': 'Fresh roasted artisan coffee beans cooling in tray',
      },
      {
        'filename': 'barista-steam.jpg',
        'dimensions': '1600 × 1066',
        'url':
            'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1200&q=80',
        'alt': 'Barista steaming milk for flat white',
      },
    ];

    final pick = samplePhotos[(newIndex - 1) % samplePhotos.length];
    final newId = 'img_${DateTime.now().millisecondsSinceEpoch}';

    final newUploaded = UploadedImage(
      id: newId,
      filename: pick['filename']!,
      dimensions: pick['dimensions']!,
      url: pick['url']!,
      alt: pick['alt']!,
    );

    uploadedImages.insert(0, newUploaded);
    selectedUploadImageId.value = newId;

    if (applyImmediately || isReplacingImageMode.value) {
      applyImageToCurrentSection(newUploaded);
      if (isReplacingImageMode.value) {
        closeAddImageView();
        selectedTab.value = 1;
      }
    } else {
      _showSnackbar(
        'editor_image_uploaded'.tr,
        '${uploadedImages.length}/$maxImageUploadLimit',
        backgroundColor: Colors.white.withValues(alpha: 0.95),
      );
    }
  }

  void deleteUploadedImage(String id) {
    MediaAssetService.shared.deleteAsset(id);
    if (selectedUploadImageId.value == id) {
      selectedUploadImageId.value = uploadedImages.firstOrNull?.id ?? '';
    }
    _showSnackbar(
      'editor_image_deleted'.tr,
      '${uploadedImages.length}/$maxImageUploadLimit',
      backgroundColor: Colors.white.withValues(alpha: 0.95),
    );
  }

  void addSelectedImageToPage() {
    final chosen =
        uploadedImages.firstWhereOrNull(
          (img) => img.id == selectedUploadImageId.value,
        ) ??
        uploadedImages.firstOrNull;
    if (chosen == null) return;

    if (isReplacingImageMode.value) {
      applyImageToCurrentSection(chosen);
      isReplacingImageMode.value = false;
      isAddingImageSubView.value = false;
      selectedTab.value = 1;
      return;
    }

    _pushUndoState();
    final ts = DateTime.now().millisecondsSinceEpoch;
    final sectionId = 'sec_image_$ts';

    final newSec = {
      'id': sectionId,
      'component': 'image',
      'variant': 'default',
      'order': 1,
      'props': {
        'url': chosen.url,
        'src': chosen.url,
        'filename': chosen.filename,
        'alt': chosen.alt.isNotEmpty ? chosen.alt : 'Website visual',
        'fit': 'crop',
        'aspectRatio': '16/10',
      },
      'styles': {'background': 'default'},
    };

    final doc =
        jsonDecode(jsonEncode(document.value ?? {})) as Map<String, dynamic>;
    doc['pages'] ??= [
      {
        'id': 'page-home',
        'title': 'Home',
        'slug': '/',
        'sections': <dynamic>[],
      },
    ];
    final pages = doc['pages'] as List;
    if (pages.isNotEmpty) {
      final sections = (pages[0]['sections'] as List? ?? [])
          .cast<Map<String, dynamic>>();

      // Insert directly after currently selected section, or at the end
      int insertIndex = sections.length;
      if (selectedSectionId.value != null &&
          selectedSectionId.value!.isNotEmpty) {
        final currentIdx = sections.indexWhere(
          (s) => s['id'] == selectedSectionId.value,
        );
        if (currentIdx != -1) {
          insertIndex = currentIdx + 1;
        }
      }

      sections.insert(insertIndex, newSec);
      for (int i = 0; i < sections.length; i++) {
        sections[i]['order'] = i;
      }
      pages[0]['sections'] = sections;
    }

    document.value = doc;
    syncDocumentToWebView();
    _saveCurrentDocument();

    selectedSectionId.value = sectionId;
    selectedSectionType.value = 'image';
    selectedElementKey.value = 'image';
    selectedElementContext.value = 'Image';
    selectedImageProps.value = Map<String, dynamic>.from(
      newSec['props'] as Map,
    );
    selectedImageFit.value = 'crop';
    final propsMap = newSec['props'] as Map<String, dynamic>;
    altTextController.text = propsMap['alt']?.toString() ?? '';

    isAddingImageSubView.value = false;
    isReplacingImageMode.value = false;
    selectedTab.value = 1;

    try {
      webViewController?.runJavaScript(
        "if (window.selectSection) { window.selectSection('$sectionId'); } "
        "setTimeout(function() { var el = document.getElementById('$sectionId'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } }, 200);",
      );
    } catch (_) {}
  }

  void updateImageFit(String fit) {
    selectedImageFit.value = fit;
    if (selectedSectionId.value == null || document.value == null) return;

    final doc = jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>;
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == selectedSectionId.value) {
            sec['props'] ??= {};
            sec['props']['fit'] = fit;
            selectedImageProps.value = Map<String, dynamic>.from(
              sec['props'] as Map,
            );
            break;
          }
        }
      }
    }
    document.value = doc;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  void updateImageAltText(String alt) {
    if (selectedSectionId.value == null || document.value == null) return;

    final doc = jsonDecode(jsonEncode(document.value!)) as Map<String, dynamic>;
    final pages = doc['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == selectedSectionId.value) {
            sec['props'] ??= {};
            sec['props']['alt'] = alt;
            selectedImageProps.value = Map<String, dynamic>.from(
              sec['props'] as Map,
            );
            break;
          }
        }
      }
    }
    document.value = doc;
    _saveCurrentDocument();
  }

  Future<void> generateAiAltText() async {
    isGeneratingAltText.value = true;
    try {
      final currentFilename = selectedImageProps['filename'] ?? 'image';
      final prompt =
          'Generate concise, accessible alt text (under 12 words) for an image named "$currentFilename" on website "${websiteName.value}". Return only the alt text sentence.';

      final res = await ApiClient.aiEdit(
        instruction: prompt,
        document: document.value,
        targetSectionId: selectedSectionId.value,
      );

      var cleanAlt = (res['summary'] as String? ?? '')
          .replaceAll('Updated alt text to:', '')
          .replaceAll('AI Edit:', '')
          .trim();
      if (cleanAlt.startsWith('"') && cleanAlt.endsWith('"')) {
        cleanAlt = cleanAlt.substring(1, cleanAlt.length - 1);
      }
      if (cleanAlt.isEmpty) {
        AppSnackbar.error('editor_ai_unavailable'.tr);
        return;
      }
      altTextController.text = cleanAlt;
      updateImageAltText(cleanAlt);
    } catch (e) {
      if (ApiClient.isSubscriptionLimitError(e)) {
        SubscriptionView.open();
        return;
      }
      AppSnackbar.error('editor_ai_unavailable'.tr);
    } finally {
      isGeneratingAltText.value = false;
    }
  }

  void deleteCurrentImageSection() {
    if (selectedSectionId.value != null) {
      deleteSection(selectedSectionId.value!);
    }
  }

  void selectSection(String sectionId) {
    selectedSectionId.value = sectionId;
    _populateSectionInputs(sectionId);
    final comp = selectedSectionType.value.capitalizeFirst ?? 'Section';
    aiPromptPlaceholder.value = 'editor_ask_ai_section'.tr;

    // Switch to Edit tab and open panel so the user sees only this section's editor
    selectedTab.value = 1;
    isPanelOpen.value = true;

    if (webViewController != null) {
      final safeId = jsonEncode(sectionId);
      webViewController!.runJavaScript(
        "if (window.selectSection) { window.selectSection($safeId); }",
      );
    }
  }

  void duplicateSection(String sectionId) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        final idx = sections.indexWhere((s) => s['id'] == sectionId);
        if (idx != -1) {
          final original = Map<String, dynamic>.from(sections[idx] as Map);
          final cloned =
              jsonDecode(jsonEncode(original)) as Map<String, dynamic>;
          final compName = (cloned['component'] as String? ?? 'section')
              .toLowerCase();
          final newId =
              'sec_${compName}_${DateTime.now().millisecondsSinceEpoch}';
          cloned['id'] = newId;
          sections.insert(idx + 1, cloned);
          for (int i = 0; i < sections.length; i++) {
            sections[i]['order'] = i;
          }
          document.value = docCopy;
          syncDocumentToWebView();
          _saveCurrentDocument();
          selectSection(newId);
          return;
        }
      }
    }
  }

  void deleteSelectedSection() {
    final secId = selectedSectionId.value;
    if (secId != null && secId.isNotEmpty) {
      deleteSection(secId);
    }
  }

  void updateText(String newText) {
    final sectionId = selectedSectionId.value;
    final key = selectedElementKey.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    _pushUndoStateForTyping('$sectionId:$key');
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['props'] ??= <String, dynamic>{};
            if (key == 'headline') {
              sec['props']['headline'] = newText;
              sec['props']['title'] = newText;
            } else if (key == 'subheadline') {
              sec['props']['subheadline'] = newText;
              sec['props']['subtitle'] = newText;
              sec['props']['description'] = newText;
            } else if (key == 'ctaText') {
              sec['props']['ctaText'] = newText;
              sec['props']['buttonText'] = newText;
            } else {
              sec['props'][key] = newText;
            }
          }
        }
      }
    }

    document.value = docCopy;

    if (webViewController != null) {
      final safeText = jsonEncode(newText);
      final safeKey = jsonEncode(key);
      final safeSecId = jsonEncode(sectionId);
      final safeSize = jsonEncode(selectedElementSize.value);
      final jsonLiteral = jsonEncode(jsonEncode(docCopy));
      webViewController!.runJavaScript(
        "if (window.updateElementText) { window.updateElementText($safeSecId, $safeKey, $safeText, $safeSize); } else if (window.updateDocument) { window.updateDocument($jsonLiteral); }",
      );
    }

    _debounceSave();
  }

  void updateSize(String size) {
    selectedElementSize.value = size;
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['props'] ??= <String, dynamic>{};
            sec['props']['headlineSize'] = size;
          }
        }
      }
    }

    document.value = docCopy;
    if (webViewController != null) {
      final safeText = jsonEncode(textController.text);
      final safeKey = jsonEncode(selectedElementKey.value);
      final safeSecId = jsonEncode(sectionId);
      final safeSize = jsonEncode(size);
      webViewController!.runJavaScript(
        "if (window.updateElementText) { window.updateElementText($safeSecId, $safeKey, $safeText, $safeSize); }",
      );
    }
    _saveCurrentDocument();
  }

  void updateCtaProperty(String key, String value) {
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    _pushUndoStateForTyping('$sectionId:$key');
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['props'] ??= <String, dynamic>{};
            sec['props'][key] = value;
            if (key == 'ctaText') sec['props']['buttonText'] = value;
            if (key == 'buttonText') sec['props']['ctaText'] = value;
            if (key == 'ctaLink') sec['props']['buttonLink'] = value;
            if (key == 'buttonLink') sec['props']['ctaLink'] = value;
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  void updateBadge(String value) {
    updateCtaProperty('badge', value);
  }

  void updateTestimonial(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= testimonialItems.length) return;
    testimonialItems[index] = item;
    _saveSectionItems('items', testimonialItems.toList());
  }

  void addTestimonial() {
    testimonialItems.add({
      'quote': 'Exceptional experience from start to finish. Highly recommend!',
      'author': 'Jane Doe',
      'role': 'Product Director',
      'avatar':
          'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
      'rating': 5,
    });
    _saveSectionItems('items', testimonialItems.toList());
  }

  void deleteTestimonial(int index) {
    if (index < 0 || index >= testimonialItems.length) return;
    testimonialItems.removeAt(index);
    _saveSectionItems('items', testimonialItems.toList());
  }

  void updateStat(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= statItems.length) return;
    statItems[index] = item;
    _saveSectionItems('metrics', statItems.toList());
    _saveSectionItems('items', statItems.toList());
  }

  void addStat() {
    statItems.add({'value': '99.9%', 'label': 'Satisfaction Rate'});
    _saveSectionItems('metrics', statItems.toList());
    _saveSectionItems('items', statItems.toList());
  }

  void deleteStat(int index) {
    if (index < 0 || index >= statItems.length) return;
    statItems.removeAt(index);
    _saveSectionItems('metrics', statItems.toList());
    _saveSectionItems('items', statItems.toList());
  }

  void updateFeature(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= featureItems.length) return;
    featureItems[index] = item;
    _saveSectionItems('items', featureItems.toList());
  }

  void addFeature() {
    featureItems.add({
      'icon': 'Sparkles',
      'title': 'New Capability',
      'description':
          'Designed for speed, clarity and delightful user experience.',
    });
    _saveSectionItems('items', featureItems.toList());
  }

  void deleteFeature(int index) {
    if (index < 0 || index >= featureItems.length) return;
    featureItems.removeAt(index);
    _saveSectionItems('items', featureItems.toList());
  }

  void _saveSectionItems(String key, List<Map<String, dynamic>> items) {
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['props'] ??= <String, dynamic>{};
            sec['props'][key] = items;
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  // --- Wix Section Layout & Styles ---
  void updateSectionStyle(String key, String value) {
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    if (key == 'background') selectedSectionBackground.value = value;
    if (key == 'textAlign') selectedSectionAlign.value = value;
    if (key == 'padding') selectedSectionPadding.value = value;

    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['styles'] ??= <String, dynamic>{};
            sec['styles'][key] = value;
          }
        }
      }
    }

    document.value = docCopy;
    if (webViewController != null) {
      final safeSecId = jsonEncode(sectionId);
      final safeStyles = jsonEncode({key: value});
      webViewController!.runJavaScript(
        "if (window.updateSectionStyles) { window.updateSectionStyles($safeSecId, $safeStyles); }",
      );
    }
    syncDocumentToWebView();
    _debounceSave();
  }

  // --- Wix Universal Properties Inspector ---
  void updateCustomProperty(String key, dynamic value) {
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    customProps[key] = value;

    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;

    if (sectionId == 'sec_navigation') {
      docCopy['navigation'] ??= <String, dynamic>{};
      docCopy['navigation'][key] = value;
    } else {
      final pages = docCopy['pages'] as List?;
      if (pages != null && pages.isNotEmpty) {
        final sections = pages[0]['sections'] as List?;
        if (sections != null) {
          for (final sec in sections) {
            if (sec['id'] == sectionId) {
              sec['props'] ??= <String, dynamic>{};
              sec['props'][key] = value;
            }
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  void addCustomProperty(String key, String value) {
    if (key.trim().isEmpty) return;
    updateCustomProperty(key.trim(), value);
  }

  void deleteCustomProperty(String key) {
    final sectionId = selectedSectionId.value;
    final doc = document.value;
    if (sectionId == null || doc == null) return;

    customProps.remove(key);

    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    if (sectionId == 'sec_navigation') {
      docCopy['navigation']?.remove(key);
    } else {
      final pages = docCopy['pages'] as List?;
      if (pages != null && pages.isNotEmpty) {
        final sections = pages[0]['sections'] as List?;
        if (sections != null) {
          for (final sec in sections) {
            if (sec['id'] == sectionId) {
              sec['props']?.remove(key);
            }
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  // --- Navigation Layer Controls ---
  Future<void> updateWebsiteTitle(String newTitle) async {
    final trimmed = newTitle.trim();
    if (trimmed.isEmpty) return;
    updateNavLogo(text: trimmed);
    navLogoTextController.text = trimmed;
    if (webViewController != null) {
      final safeTitle = jsonEncode(trimmed);
      webViewController!.runJavaScript(
        "if (window.updateWebsiteTitle) { window.updateWebsiteTitle($safeTitle); }",
      );
    }
    if (websiteId.isNotEmpty) {
      try {
        await ApiClient.updateWebsiteMetadata(websiteId, name: trimmed);
      } catch (_) {}
    }
  }

  void updateNavLogo({String? text, String? src}) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['navigation'] ??= <String, dynamic>{};
    docCopy['navigation']['logo'] ??= <String, dynamic>{};
    if (text != null) {
      docCopy['navigation']['logo']['text'] = text;
      docCopy['site']?['name'] = text;
      websiteName.value = text;
    }
    if (src != null) {
      docCopy['navigation']['logo']['src'] = src;
    }
    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  void updateFavicon(String url) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['site'] ??= <String, dynamic>{};
    docCopy['site']['favicon'] = url;
    faviconUrl.value = url;
    faviconController.text = url;
    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  Future<void> pickAndSetLogo() async {
    if (Platform.environment.containsKey('FLUTTER_TEST')) {
      const sampleLogo =
          'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=200&q=80';
      navLogoSrcController.text = sampleLogo;
      updateNavLogo(src: sampleLogo);
      return;
    }

    try {
      final picker = ImagePicker();
      final XFile? pickedFile = await picker.pickImage(
        source: ImageSource.gallery,
        maxWidth: 800,
        maxHeight: 800,
        imageQuality: 90,
      );
      if (pickedFile == null) return;
      final bytes = await pickedFile.readAsBytes();
      final ext = pickedFile.name.split('.').last.toLowerCase();
      final mime = ext == 'png'
          ? 'image/png'
          : (ext == 'svg' ? 'image/svg+xml' : 'image/jpeg');
      final base64Data = base64Encode(bytes);
      final dataUrl = 'data:$mime;base64,$base64Data';
      navLogoSrcController.text = dataUrl;
      updateNavLogo(src: dataUrl);
    } catch (e) {
      debugPrint('pickAndSetLogo error: $e');
    }
  }

  Future<void> pickAndSetFavicon() async {
    if (Platform.environment.containsKey('FLUTTER_TEST')) {
      const sampleFavicon =
          'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=64&q=80';
      updateFavicon(sampleFavicon);
      return;
    }

    try {
      final picker = ImagePicker();
      final XFile? pickedFile = await picker.pickImage(
        source: ImageSource.gallery,
        maxWidth: 256,
        maxHeight: 256,
        imageQuality: 90,
      );
      if (pickedFile == null) return;
      final bytes = await pickedFile.readAsBytes();
      final ext = pickedFile.name.split('.').last.toLowerCase();
      final mime = ext == 'png'
          ? 'image/png'
          : (ext == 'ico' ? 'image/x-icon' : 'image/jpeg');
      final base64Data = base64Encode(bytes);
      final dataUrl = 'data:$mime;base64,$base64Data';
      updateFavicon(dataUrl);
    } catch (e) {
      debugPrint('pickAndSetFavicon error: $e');
    }
  }

  void updateNavItem(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= navItems.length) return;
    navItems[index] = item;
    _saveNavItems();
  }

  void addNavItem() {
    navItems.add({'label': 'New Link', 'href': '#'});
    _saveNavItems();
  }

  void deleteNavItem(int index) {
    if (index < 0 || index >= navItems.length) return;
    navItems.removeAt(index);
    _saveNavItems();
  }

  void _saveNavItems() {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();
    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['navigation'] ??= <String, dynamic>{};
    docCopy['navigation']['items'] = navItems.toList();
    document.value = docCopy;
    syncDocumentToWebView();
    _debounceSave();
  }

  // --- Footer Controls ---
  void updateFooterCopyright(String copy) {
    updateCtaProperty('copyright', copy);
  }

  void updateFooterLink(int index, Map<String, dynamic> link) {
    if (index < 0 || index >= footerLinks.length) return;
    footerLinks[index] = link;
    _saveSectionItems('links', footerLinks.toList());
  }

  void addFooterLink() {
    footerLinks.add({'label': 'Privacy Policy', 'href': '#privacy'});
    _saveSectionItems('links', footerLinks.toList());
  }

  void deleteFooterLink(int index) {
    if (index < 0 || index >= footerLinks.length) return;
    footerLinks.removeAt(index);
    _saveSectionItems('links', footerLinks.toList());
  }

  // --- Products & Pricing Controls ---
  void updateProduct(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= productItems.length) return;
    productItems[index] = item;
    _saveSectionItems('items', productItems.toList());
  }

  void addProduct() {
    productItems.add({
      'name': 'Premium Plan',
      'price': '\$29.00',
      'description':
          'Full access to all premium features, unlimited sites and priority support.',
      'buttonText': 'Get Started',
      'buttonLink': '#checkout',
    });
    _saveSectionItems('items', productItems.toList());
  }

  void deleteProduct(int index) {
    if (index < 0 || index >= productItems.length) return;
    productItems.removeAt(index);
    _saveSectionItems('items', productItems.toList());
  }

  // --- FAQ Controls ---
  void updateFaq(int index, Map<String, dynamic> item) {
    if (index < 0 || index >= faqItems.length) return;
    faqItems[index] = item;
    _saveSectionItems('items', faqItems.toList());
  }

  void addFaq() {
    faqItems.add({
      'question': 'How does it work?',
      'answer':
          'Simply select a template, customize your content, and publish instantly.',
    });
    _saveSectionItems('items', faqItems.toList());
  }

  void deleteFaq(int index) {
    if (index < 0 || index >= faqItems.length) return;
    faqItems.removeAt(index);
    _saveSectionItems('items', faqItems.toList());
  }

  // --- Gallery Controls ---
  void updateGalleryImage(int index, Map<String, dynamic> img) {
    if (index < 0 || index >= galleryImages.length) return;
    galleryImages[index] = img;
    _saveSectionItems('images', galleryImages.toList());
    _saveSectionItems('items', galleryImages.toList());
  }

  void addGalleryImage() {
    galleryImages.add({
      'url':
          'https://images.unsplash.com/photo-1554118811-1e0d58224f24?auto=format&fit=crop&w=800&q=80',
      'alt': 'Gallery photo',
      'caption': 'Creative showcase',
    });
    _saveSectionItems('images', galleryImages.toList());
    _saveSectionItems('items', galleryImages.toList());
  }

  void deleteGalleryImage(int index) {
    if (index < 0 || index >= galleryImages.length) return;
    galleryImages.removeAt(index);
    _saveSectionItems('images', galleryImages.toList());
    _saveSectionItems('items', galleryImages.toList());
  }

  // --- Contact / Visit Controls ---
  void updateContactDetail(String key, String value) {
    updateCtaProperty(key, value);
  }

  void moveSection(String sectionId, String direction) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        final idx = sections.indexWhere((s) => s['id'] == sectionId);
        if (idx != -1) {
          if (direction == 'up' && idx > 0) {
            final temp = sections[idx];
            sections[idx] = sections[idx - 1];
            sections[idx - 1] = temp;
          } else if (direction == 'down' && idx < sections.length - 1) {
            final temp = sections[idx];
            sections[idx] = sections[idx + 1];
            sections[idx + 1] = temp;
          }
          for (int i = 0; i < sections.length; i++) {
            sections[i]['order'] = i;
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _scrollCanvasToSection(sectionId);
    _saveCurrentDocument();
  }

  /// Keeps a section in view on the canvas after it moved. The renderer
  /// re-renders the new order first, hence the short delay.
  void _scrollCanvasToSection(String sectionId) {
    if (webViewController == null) return;
    try {
      final safeId = jsonEncode(sectionId);
      webViewController!.runJavaScript(
        "setTimeout(function () { if (window.selectSection) { window.selectSection($safeId); } }, 150);",
      );
    } catch (_) {}
  }

  void toggleSectionVisibility(String sectionId) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        for (final sec in sections) {
          if (sec['id'] == sectionId) {
            sec['visible'] = !(sec['visible'] ?? true);
          }
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  void deleteSection(String sectionId) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null) {
        sections.removeWhere((s) => s['id'] == sectionId);
        for (int i = 0; i < sections.length; i++) {
          sections[i]['order'] = i;
        }
      }
    }

    document.value = docCopy;
    if (selectedSectionId.value == sectionId) {
      selectedSectionId.value = null;
      selectedSectionType.value = '';
      selectedImageProps.clear();
      // Back to the section list, where the change is visible. Only an
      // empty page goes to the add-section gallery.
      final remaining = (pages != null && pages.isNotEmpty)
          ? (pages[0]['sections'] as List?)?.length ?? 0
          : 0;
      selectedTab.value = remaining == 0 ? 0 : 2;
      aiPromptPlaceholder.value = 'editor_ask_ai_site'.tr;
    }

    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  void reorderSections(int oldIndex, int newIndex) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    final pages = docCopy['pages'] as List?;
    if (pages != null && pages.isNotEmpty) {
      final sections = pages[0]['sections'] as List?;
      if (sections != null && sections.length > 1) {
        if (oldIndex < newIndex) {
          newIndex -= 1;
        }
        final item = sections.removeAt(oldIndex);
        sections.insert(newIndex, item);
        for (int i = 0; i < sections.length; i++) {
          sections[i]['order'] = i;
        }
      }
    }

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  // Design Tab: Apply Color Preset
  void selectColorPreset(ColorPreset preset) {
    selectedColorPreset.value = preset.name;
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['site'] ??= {};
    docCopy['site']['theme'] ??= {};
    docCopy['site']['theme']['colors'] = {
      ...(docCopy['site']['theme']['colors'] ?? {}),
      ...preset.themeColors,
    };

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();

    AppSnackbar.info(
      'editor_applied_palette'.trParams({'name': preset.name}),
      title: 'editor_theme_updated_title'.tr,
      duration: const Duration(seconds: 1),
    );
  }

  // Design Tab: Apply Font Preset
  void selectFontPreset(FontPreset preset) {
    selectedFontPreset.value = preset.name;
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['site'] ??= {};
    docCopy['site']['theme'] ??= {};
    docCopy['site']['theme']['typography'] ??= {};
    docCopy['site']['theme']['typography']['headingFamily'] = preset.family;

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();

    AppSnackbar.info(
      'editor_applied_typography'.trParams({'name': preset.name}),
      title: 'editor_typography_updated_title'.tr,
      duration: const Duration(seconds: 1),
    );
  }

  void updateThemeColor(String hex) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['site'] ??= {};
    docCopy['site']['theme'] ??= {};
    docCopy['site']['theme']['colors'] ??= {};
    docCopy['site']['theme']['colors']['primary'] = hex;

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  void updateTypography(String headingFamily) {
    final doc = document.value;
    if (doc == null) return;
    _pushUndoState();

    final docCopy = jsonDecode(jsonEncode(doc)) as Map<String, dynamic>;
    docCopy['site'] ??= {};
    docCopy['site']['theme'] ??= {};
    docCopy['site']['theme']['typography'] ??= {};
    docCopy['site']['theme']['typography']['headingFamily'] = headingFamily;

    document.value = docCopy;
    syncDocumentToWebView();
    _saveCurrentDocument();
  }

  void _debounceSave() {
    _saveDebounceTimer?.cancel();
    _saveDebounceTimer = Timer(const Duration(milliseconds: 600), () {
      _saveCurrentDocument();
    });
  }

  /// Copies the public link. Before the first publish that link doesn't work
  /// yet, so say so and offer to publish instead of handing out a dead URL.
  void copyLiveLink() {
    if (!isPublished.value && websiteId.isNotEmpty) {
      AppSnackbar.info('editor_publish_to_get_link'.tr);
      return;
    }
    final url = liveSiteUrl;
    Clipboard.setData(ClipboardData(text: url));
    AppSnackbar.copied(message: '${'editor_site_link_copied'.tr}: $url');
  }

  /// Saves a pending debounced edit now, so the last change isn't lost when
  /// the user leaves the editor within the debounce window.
  Future<void> flushPendingSave() async {
    final timer = _saveDebounceTimer;
    if (timer == null || !timer.isActive) return;
    timer.cancel();
    await _saveCurrentDocument();
  }

  /// Leaves the editor for the dashboard. If the site has never been
  /// published, first asks whether to publish, so the user isn't left with a
  /// draft nobody can see.
  Future<void> requestExit() async {
    if (!isPublished.value && websiteId.isNotEmpty && !isPublishing.value) {
      final choice = await Get.bottomSheet<String>(
        const EditorExitPrompt(),
        isScrollControlled: true,
      );
      if (choice == 'publish') {
        await publishWebsite();
        return;
      }
      if (choice != 'leave') return;
    }
    await exitEditor();
  }

  Future<void> exitEditor() async {
    await flushPendingSave();
    setPortrait();
    Get.offAllNamed(AppRoutes.dashboard);
  }

  Future<void> _saveCurrentDocument() async {
    final doc = document.value;
    if (doc == null || websiteId.isEmpty) return;

    isSaving.value = true;
    try {
      final res = await ApiClient.updateWebsiteDocument(websiteId, doc);
      final website = res['website'] as Map<String, dynamic>?;
      final currentRev = website?['current_revision'] as Map<String, dynamic>?;

      revisionNumber.value =
          currentRev?['revision_number'] ?? (revisionNumber.value + 1);

      if (Get.isRegistered<DashboardController>()) {
        Get.find<DashboardController>().loadData();
      }
    } catch (_) {
    } finally {
      isSaving.value = false;
    }
  }

  Future<void> publishWebsite() async {
    isPublishing.value = true;
    try {
      final res = await ApiClient.publishWebsite(websiteId);
      final liveUrl = res['live_url'] as String? ?? liveSiteUrl;
      isPublished.value = true;
      showWelcomeCard.value = false;

      if (Get.isRegistered<DashboardController>()) {
        Get.find<DashboardController>().loadData();
      }

      try {
        final doc = document.value;
        final siteName = doc != null
            ? (doc['site']?['name']?.toString() ?? 'Your website')
            : 'Your website';
        NotificationService.instance.showSiteLiveNotification(
          siteName: siteName,
          url: liveUrl,
        );
      } catch (_) {}

      AdService.instance.showVideoAd(adTag: 'editor_publish_website');

      Get.dialog(
        AlertDialog(
          backgroundColor: Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(20),
          ),
          title: Row(
            children: [
              const Icon(LucideIcons.circleCheck, color: Color(0xFF10B981)),
              const SizedBox(width: 10),
              Text(
                'editor_published_title'.tr,
                // The card is always white; without a colour the dark
                // theme's white title text disappeared on it.
                style: const TextStyle(
                  fontWeight: FontWeight.bold,
                  fontSize: 18,
                  color: Color(0xFF0F172A),
                ),
              ),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'editor_published_desc'.tr,
                style: const TextStyle(fontSize: 14, color: Color(0xFF64748B)),
              ),
              const SizedBox(height: 14),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 8,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFFF1F5F9),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: SelectableText(
                        liveUrl,
                        style: const TextStyle(
                          color: Color(0xFF0F172A),
                          fontWeight: FontWeight.bold,
                          fontSize: 13,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    IconButton(
                      icon: const Icon(
                        LucideIcons.copy,
                        size: 16,
                        color: Color(0xFF475569),
                      ),
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(),
                      onPressed: () {
                        Clipboard.setData(ClipboardData(text: liveUrl));
                        AppSnackbar.success('editor_site_link_copied'.tr);
                      },
                      tooltip: 'editor_copy_link'.tr,
                    ),
                  ],
                ),
              ),
            ],
          ),
          actions: [
            ElevatedButton(
              onPressed: () => Get.back(),
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF0F172A),
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(999),
                ),
                padding: const EdgeInsets.symmetric(
                  horizontal: 20,
                  vertical: 10,
                ),
              ),
              child: Text('common_done'.tr),
            ),
          ],
        ),
      );
    } catch (e) {
      if (ApiClient.isSubscriptionLimitError(e)) {
        SubscriptionView.open();
        return;
      }
      AppSnackbar.error(e.toString(), title: 'common_error'.tr);
    } finally {
      isPublishing.value = false;
    }
  }

  void setViewport(ViewportMode mode) {
    viewport.value = mode;
  }

  double? get viewportWidth {
    switch (viewport.value) {
      case ViewportMode.mobile:
        return 375;
      case ViewportMode.tablet:
        return 600;
      case ViewportMode.desktop:
        return null;
    }
  }

  List<Map<String, dynamic>> get currentSections {
    final doc = document.value;
    if (doc == null) return [];
    final pages = doc['pages'] as List?;
    if (pages == null || pages.isEmpty) return [];
    return List<Map<String, dynamic>>.from(pages[0]['sections'] ?? []);
  }

  @override
  void onClose() {
    // Restore portrait lock when leaving editor screen
    SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
    // Leaving through any route (e.g. system back) must not drop the last edit.
    if (_saveDebounceTimer?.isActive ?? false) {
      _saveDebounceTimer!.cancel();
      _saveCurrentDocument();
    }
    aiPromptController.dispose();
    aiCustomPromptController.dispose();
    textController.dispose();
    subheadlineController.dispose();
    ctaTextController.dispose();
    ctaLinkController.dispose();
    secondaryCtaTextController.dispose();
    secondaryCtaLinkController.dispose();
    badgeController.dispose();
    navLogoTextController.dispose();
    navLogoSrcController.dispose();
    faviconController.dispose();
    footerCopyrightController.dispose();
    contactEmailController.dispose();
    contactPhoneController.dispose();
    contactAddressController.dispose();
    contactHoursController.dispose();
    super.onClose();
  }
}
