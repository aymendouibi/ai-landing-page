import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:aibuilder/core/localization/app_translations.dart';
import 'package:aibuilder/features/editor/editor_controller.dart';
import 'package:aibuilder/features/templates/services/template_html_compiler.dart';
import 'package:aibuilder/features/site_setup/site_style_presets.dart';

Map<String, dynamic> _doc() => {
  'id': 'site',
  'pages': [
    {
      'id': 'p1',
      'sections': [
        {
          'id': 'sec_hero',
          'component': 'hero',
          'props': {
            'headline': 'Wood-fired pizza.',
            'image': {'src': 'https://example.test/pizza.jpg', 'alt': ''},
          },
        },
        {
          'id': 'sec_about',
          'component': 'about',
          'props': {
            'title': 'Our story',
            'image': {'src': 'https://example.test/oven.jpg', 'alt': ''},
          },
        },
      ],
    },
  ],
};

List<Map> _sections(EditorController c) =>
    ((c.document.value!['pages'] as List).first['sections'] as List)
        .cast<Map>();

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    Get.reset();
    SharedPreferences.setMockInitialValues({});
    Get.addTranslations(AppTranslations().keys);
    Get.locale = const Locale('en', 'US');
  });

  tearDown(Get.reset);

  test('a new section is selected with its own type and neutral copy', () {
    final controller = EditorController();
    controller.document.value = _doc();

    controller.addSection('products');

    final added = _sections(controller).last;
    expect(controller.selectedSectionId.value, added['id']);
    expect(controller.selectedSectionType.value, 'products');
    expect(controller.selectedTab.value, 1);
    expect(controller.isPanelOpen.value, isTrue);

    final props = added['props'] as Map;
    expect(props['title'], 'What we offer');
    final items = (props['items'] as List).cast<Map>();
    expect(items, hasLength(3));
    // No coffee-shop leftovers, and photos come from the site itself.
    expect(items.first['name'], 'Item 1');
    expect(items.first['price'], '');
    expect(
      items.map((i) => i['image']),
      everyElement(startsWith('https://example.test/')),
    );
  });

  test('undoing an add leaves the removed section instead of editing it', () {
    final controller = EditorController();
    controller.document.value = _doc();

    controller.addSection('text');
    expect(controller.selectedTab.value, 1);

    controller.undo();

    expect(_sections(controller), hasLength(2));
    expect(controller.selectedSectionId.value, isNull);
    expect(controller.selectedSectionType.value, '');
    expect(controller.selectedTab.value, 2); // section list
  });

  test('deleting the selected section returns to the section list', () {
    final controller = EditorController();
    controller.document.value = _doc();
    controller.selectSection('sec_about');

    controller.deleteSection('sec_about');

    expect(controller.selectedSectionId.value, isNull);
    expect(controller.selectedTab.value, 2);
  });

  test('deleting the last section goes to the add-section gallery', () {
    final controller = EditorController();
    controller.document.value = {
      'pages': [
        {
          'sections': [
            {'id': 'only', 'component': 'text', 'props': {}},
          ],
        },
      ],
    };
    controller.selectSection('only');

    controller.deleteSection('only');

    expect(controller.selectedTab.value, 0);
  });

  test('new editor strings exist in all 8 languages', () {
    final keys = AppTranslations().keys;
    expect(keys.length, 8);
    for (final locale in keys.values) {
      for (final k in const [
        'editor_upload_limit',
        'editor_image_uploaded',
        'editor_image_deleted',
        'editor_replace_image',
        'editor_add_image',
        'editor_image_upload_failed',
      'setup_language_title',
      'setup_language_hint',
      'setup_language_template_hint',
      'templates_translation_failed',
        'ph_hero_headline',
        'ph_hero_sub',
        'ph_cta_button',
        'ph_products_title',
        'ph_products_sub',
        'ph_item_name',
        'ph_item_desc',
        'ph_story_headline',
        'ph_story_body',
        'ph_gallery_title',
        'ph_gallery_sub',
        'ph_text_headline',
        'ph_text_sub',
        'ph_visit_title',
        'ph_cta_headline',
        'ph_cta_desc',
      ]) {
        expect(locale[k], isNotNull, reason: 'missing $k');
      }
      expect(locale['ph_item_name'], contains('@n'));
      expect(locale['editor_upload_limit'], contains('@max'));
    }
  });

  test('template preview accepts images stored as {src, alt} maps', () {
    final html = TemplateHtmlCompiler.compileHtml(_doc());

    expect(html, contains('https://example.test/oven.jpg'));
  });

  test('AI proposals keep empty styles as maps (PHP returns [])', () {
    final original = {
      'site': {'settings': {}},
      'pages': [
        {
          'id': 'page_home',
          'sections': [
            {'id': 'sec_hero', 'component': 'hero', 'props': {'headline': 'Long'}, 'styles': {}},
          ],
        },
      ],
    };
    // Shape of a real production /ai/edit reply.
    final proposed = {
      'site': {'settings': []},
      'pages': [
        {
          'id': 'page_home',
          'sections': [
            {'id': 'sec_hero', 'component': 'hero', 'props': {'headline': 'Short'}, 'styles': []},
            {'id': 'sec_new', 'component': 'faq', 'props': {'items': []}, 'styles': []},
          ],
        },
      ],
    };

    final fixed = EditorController.restoreEmptyMaps(proposed, original) as Map;
    final sections = fixed['pages'][0]['sections'] as List;

    expect(fixed['site']['settings'], isA<Map>());
    expect(sections[0]['styles'], isA<Map>());
    expect(sections[0]['props']['headline'], 'Short');
    expect(sections[1]['styles'], isA<Map>());
    // A real empty list stays a list.
    expect(sections[1]['props']['items'], isA<List>());
  });

  test('base64 images are swapped out of AI requests and put back', () {
    final big = 'data:image/jpeg;base64,${'A' * 5000}';
    final doc = {
      'pages': [
        {
          'sections': [
            {'id': 's', 'props': {'image': {'src': big}, 'headline': 'Hi'}},
          ],
        },
      ],
    };
    final stash = <String, String>{};

    final sent = EditorController.swapInlineImages(doc, stash);
    final sentImage = sent['pages'][0]['sections'][0]['props']['image']['src'];

    expect(sentImage, 'inline-image-0');
    expect(stash['inline-image-0'], big);

    final back = EditorController.restoreInlineImages(sent, stash);
    expect(back['pages'][0]['sections'][0]['props']['image']['src'], big);
    expect(back['pages'][0]['sections'][0]['props']['headline'], 'Hi');
  });

  test('the chosen site language is written into the document', () {
    const setup = SiteSetupResult(name: 'Dar Salam', language: 'ar');
    final doc = setup.applyTo({
      'site': {'name': 'x', 'settings': []},
      'pages': [],
    });

    expect(doc['site']['settings']['language'], 'ar');
    expect(doc['site']['settings']['direction'], 'rtl');
    expect(SiteLanguages.defaultFor('fr'), 'fr');
    expect(SiteLanguages.defaultFor('sw'), 'en');
  });
}

