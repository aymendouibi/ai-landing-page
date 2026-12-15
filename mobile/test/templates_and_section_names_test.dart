import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:aibuilder/core/localization/app_translations.dart';
import 'package:aibuilder/features/editor/widgets/section_names.dart';
import 'package:aibuilder/features/templates/templates_controller.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    Get.reset();
    Get.addTranslations(AppTranslations().keys);
    Get.locale = const Locale('fr', 'FR');
  });

  tearDown(Get.reset);

  test('Startups tab no longer matches industries that merely contain "ai"', () {
    // Not registered with Get, so onInit (network, ads) does not run.
    final controller = TemplatesController();
    controller.templates.assignAll([
      {'id': '1', 'name': 'Shop', 'industry': 'Retail'},
      {'id': '2', 'name': 'Salon', 'industry': 'Hair salon'},
      {'id': '3', 'name': 'Bot', 'industry': 'AI assistant'},
    ]);
    controller.setTab('Startups');

    final ids = controller.filteredTemplates.map((t) => t['id']).toList();
    expect(ids, ['3']);
  });

  test('a new controller is not busy creating a site', () {
    expect(TemplatesController().isCreating.value, isFalse);
  });

  test('sections get translated names instead of component ids', () {
    expect(sectionDisplayName('hero'), 'En-tête');
    expect(sectionDisplayName('faq'), 'FAQ');
    expect(sectionDisplayName('testimonials'), 'Avis');
    expect(sectionDisplayName('something_new'), 'Something_new');
  });

  test('new keys exist in all 8 languages', () {
    for (final locale in AppTranslations().keys.values) {
      for (final k in const [
        'section_pricing',
        'section_features',
        'section_faq',
        'section_testimonials',
        'section_statistics',
        'templates_no_project',
        'templates_create_failed',
        'templates_creating',
      ]) {
        expect(locale.containsKey(k), isTrue, reason: k);
      }
    }
  });
}
