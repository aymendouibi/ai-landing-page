import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:aibuilder/core/localization/app_translations.dart';
import 'package:aibuilder/features/editor/editor_controller.dart';

Map<String, dynamic> _doc() => {
  'id': 'site',
  'pages': [
    {
      'id': 'p1',
      'sections': [
        {
          'id': 'sec_hero',
          'component': 'hero',
          'props': {'headline': 'Good coffee.'},
        },
        {
          'id': 'sec_products',
          'component': 'products',
          'props': {'headline': 'Our roasts', 'items': []},
        },
      ],
    },
  ],
};

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    Get.reset();
    SharedPreferences.setMockInitialValues({});
  });

  tearDown(Get.reset);

  test('opening the editor selects the first section with its own type', () {
    final controller = EditorController();
    controller.document.value = _doc();

    controller.autoSelectInitialElement();

    expect(controller.selectedSectionId.value, 'sec_hero');
    expect(controller.selectedSectionType.value, 'hero');
    expect(controller.textController.text, 'Good coffee.');
    expect(controller.isPanelOpen.value, isFalse);
  });

  test('Edit with nothing selected opens the first section, not an empty panel', () {
    final controller = EditorController();
    controller.document.value = _doc();
    controller.selectedSectionId.value = null;

    controller.openTab(1);

    expect(controller.selectedSectionId.value, 'sec_hero');
    expect(controller.selectedTab.value, 1);
    expect(controller.isPanelOpen.value, isTrue);
  });

  test('new editor strings exist in all 8 languages', () {
    final keys = AppTranslations().keys;
    expect(keys.length, 8);
    for (final locale in keys.values) {
      for (final k in const [
        'editor_more_options',
        'editor_fewer_options',
        'editor_untitled_item',
      ]) {
        expect(locale.containsKey(k), isTrue, reason: k);
      }
      expect(locale['editor_item_num'], contains('@num'));
    }
  });
}
