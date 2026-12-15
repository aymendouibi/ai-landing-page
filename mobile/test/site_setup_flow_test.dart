import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:aibuilder/core/localization/app_translations.dart';
import 'package:aibuilder/core/localization/languages/ar_sa.dart';
import 'package:aibuilder/core/localization/languages/de_de.dart';
import 'package:aibuilder/core/localization/languages/en_us.dart';
import 'package:aibuilder/core/localization/languages/es_es.dart';
import 'package:aibuilder/core/localization/languages/fr_fr.dart';
import 'package:aibuilder/core/localization/languages/ja_jp.dart';
import 'package:aibuilder/core/localization/languages/pt_br.dart';
import 'package:aibuilder/core/localization/languages/zh_cn.dart';
import 'package:aibuilder/features/dashboard/dashboard_controller.dart';
import 'package:aibuilder/features/site_setup/site_setup_screen.dart';
import 'package:aibuilder/features/site_setup/site_style_presets.dart';

Map<String, dynamic> templateDoc() => {
  'schema_version': 1,
  'site': {
    'name': 'Kite Yoga',
    'theme': {
      'colors': {
        'primary': '#5D6B50',
        'background': '#FAF8F4',
        'text': {'primary': '#2D3428'},
      },
      'typography': {'headingFamily': 'Marcellus', 'bodyFamily': 'Nunito Sans'},
    },
    'settings': {'googleFonts': ['Marcellus', 'Nunito Sans']},
  },
  'navigation': {
    'logo': {'text': 'Kite Yoga'},
    'items': [],
  },
  'pages': [],
};

Widget app(Widget child) => GetMaterialApp(
  translations: AppTranslations(),
  locale: const Locale('en', 'US'),
  home: child,
);

void main() {
  setUp(Get.reset);

  testWidgets('name first, then style, then create with the choices', (
    tester,
  ) async {
    SiteSetupResult? created;
    await tester.pumpWidget(
      app(
        SiteSetupScreen(
          baseDocument: DashboardController.blankDocument(),
          fromTemplate: false,
          onCreate: (r) async => created = r,
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Continue is disabled until there is a name.
    final next = find.byKey(const Key('setup_next'));
    expect(tester.widget<ElevatedButton>(next).onPressed, isNull);

    await tester.enterText(find.byKey(const Key('setup_name_field')), 'Sage & Stone');
    await tester.pump();
    await tester.tap(next);
    await tester.pumpAndSettle();

    // Step 2: blank sites have no "template's own" option.
    expect(find.byKey(const Key('setup_preview')), findsOneWidget);
    expect(find.byKey(const Key('palette_original')), findsNothing);
    expect(find.text('Sage & Stone'), findsOneWidget);

    await tester.tap(find.byKey(const Key('palette_sage')));
    await tester.scrollUntilVisible(find.byKey(const Key('font_editorial')), 200);
    await tester.tap(find.byKey(const Key('font_editorial')));
    await tester.pump();
    await tester.tap(next);
    await tester.pumpAndSettle();

    expect(created?.name, 'Sage & Stone');
    expect(created?.palette?.id, 'sage');
    expect(created?.fonts?.heading, 'Fraunces');

    final doc = created!.applyTo(DashboardController.blankDocument());
    expect(doc['site']['name'], 'Sage & Stone');
    expect(doc['navigation']['logo']['text'], 'Sage & Stone');
    expect(doc['site']['theme']['colors']['primary'], '#4F6B4A');
    expect(doc['site']['settings']['googleFonts'], ['Fraunces', 'Karla']);
  });

  testWidgets('a template keeps its own look unless the user changes it', (
    tester,
  ) async {
    SiteSetupResult? created;
    await tester.pumpWidget(
      app(
        SiteSetupScreen(
          baseDocument: templateDoc(),
          fromTemplate: true,
          onCreate: (r) async => created = r,
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('setup_name_field')), 'Flow Studio');
    await tester.pump();
    await tester.tap(find.byKey(const Key('setup_next')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('palette_original')), findsOneWidget);
    await tester.tap(find.byKey(const Key('setup_next')));
    await tester.pumpAndSettle();

    expect(created?.themeOverrides, isNull);
    final doc = created!.applyTo(templateDoc());
    expect(doc['site']['theme']['colors']['primary'], '#5D6B50');
    expect(doc['site']['theme']['typography']['headingFamily'], 'Marcellus');
    expect(doc['navigation']['logo']['text'], 'Flow Studio');
  });

  test('every setup string is translated in all languages', () {
    final keys = enUS.keys.where((k) => k.startsWith('setup_')).toList();
    expect(keys, isNotEmpty);
    for (final lang in [arSA, deDE, esES, frFR, jaJP, ptBR, zhCN]) {
      for (final k in keys) {
        expect(lang.containsKey(k), isTrue, reason: k);
      }
    }
  });
}
