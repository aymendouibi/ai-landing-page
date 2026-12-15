import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:aibuilder/core/localization/app_translations.dart';
import 'package:aibuilder/features/editor/editor_controller.dart';
import 'package:aibuilder/features/editor/editor_screen.dart';
import 'package:aibuilder/features/editor/widgets/editor_bottom_dock.dart';
import 'package:aibuilder/features/editor/widgets/editor_onboarding.dart';
import 'package:aibuilder/features/editor/widgets/editor_top_bar.dart';

Widget buildTestApp(Widget child, {Locale locale = const Locale('en', 'US')}) {
  return GetMaterialApp(
    translations: AppTranslations(),
    locale: locale,
    home: Scaffold(body: child),
  );
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late EditorController controller;

  setUp(() {
    SharedPreferences.setMockInitialValues({});
    Get.reset();
    controller = EditorController();
    Get.put<EditorController>(controller);
  });

  test('editor opens in portrait by default', () async {
    await Future<void>.delayed(Duration.zero);
    expect(controller.isLandscape.value, isFalse);
  });

  for (final size in const [Size(360, 640), Size(667, 375)]) {
    for (final locale in const [Locale('en', 'US'), Locale('de', 'DE')]) {
      testWidgets(
        'welcome card fits ${size.width.toInt()}x${size.height.toInt()} in $locale',
        (tester) async {
          FlutterErrorDetails? caught;
          final oldHandler = FlutterError.onError;
          FlutterError.onError = (d) => caught = d;
          tester.view.physicalSize = size;
          tester.view.devicePixelRatio = 1.0;

          await tester.pumpWidget(buildTestApp(
            Align(
              alignment: Alignment.bottomCenter,
              child: ConstrainedBox(
                constraints: BoxConstraints(maxHeight: size.height * 0.75),
                child: EditorWelcomeCard(controller: controller),
              ),
            ),
            locale: locale,
          ));
          await tester.pumpAndSettle();

          FlutterError.onError = oldHandler;
          tester.view.resetPhysicalSize();
          expect(caught, isNull);
        },
      );
    }
  }

  testWidgets('welcome card actions dismiss it and open the right tool',
      (tester) async {
    controller.showWelcomeCard.value = true;
    await tester.pumpWidget(
      buildTestApp(EditorWelcomeCard(controller: controller)),
    );

    await tester.tap(find.text('Change colors and fonts'));
    await tester.pump();
    expect(controller.showWelcomeCard.value, isFalse);
    expect(controller.isPanelOpen.value, isTrue);
    expect(controller.selectedTab.value, 3);

    controller.showWelcomeCard.value = true;
    await tester.tap(find.byKey(const Key('editor_welcome_close')));
    await tester.pump();
    expect(controller.showWelcomeCard.value, isFalse);
  });

  testWidgets('leaving an unpublished site asks first; keep editing stays',
      (tester) async {
    controller.websiteId = 'site-1';
    controller.isPublished.value = false;
    await tester.pumpWidget(buildTestApp(const SizedBox()));

    final exit = controller.requestExit();
    await tester.pumpAndSettle();
    expect(find.text("Your site isn't live yet"), findsOneWidget);

    await tester.tap(find.byKey(const Key('editor_exit_keep_editing')));
    await tester.pumpAndSettle();
    await exit;
    expect(find.text("Your site isn't live yet"), findsNothing);
    expect(controller.isPublishing.value, isFalse);
  });

  testWidgets('exit prompt returns the chosen action', (tester) async {
    await tester.pumpWidget(buildTestApp(const SizedBox()));

    final publish = Get.bottomSheet<String>(const EditorExitPrompt());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('editor_exit_publish')));
    await tester.pumpAndSettle();
    expect(await publish, 'publish');

    final leave = Get.bottomSheet<String>(const EditorExitPrompt());
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('editor_exit_leave')));
    await tester.pumpAndSettle();
    expect(await leave, 'leave');
  });

  testWidgets('editor body is laid out full-size with the welcome card hidden',
      (tester) async {
    SharedPreferences.setMockInitialValues({'has_seen_editor_showcase': true});
    tester.view.physicalSize = const Size(402, 874);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(GetMaterialApp(
      translations: AppTranslations(),
      locale: const Locale('en', 'US'),
      home: const EditorScreen(),
    ));
    await tester.pump(const Duration(seconds: 1));

    expect(controller.showWelcomeCard.value, isFalse);
    final dock = tester.getRect(find.byType(EditorFloatingBottomDock));
    expect(dock.height, greaterThan(50));
    expect(dock.bottom, greaterThan(800));

    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 1));
  });

  testWidgets('dock offers three tools and extras live in the more menu',
      (tester) async {
    tester.view.physicalSize = const Size(402, 874);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(buildTestApp(Column(children: [
      EditorTopBar(controller: controller),
      EditorFloatingBottomDock(controller: controller),
    ])));

    expect(find.byType(EditorDockItem), findsNWidgets(3));

    await tester.tap(find.text('Sections'));
    expect(controller.selectedTab.value, 2);

    await tester.tap(find.byKey(const Key('editor_more_menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Computer preview'));
    await tester.pumpAndSettle();
    expect(controller.viewport.value, ViewportMode.desktop);
  });
}
