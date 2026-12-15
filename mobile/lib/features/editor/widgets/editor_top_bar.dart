import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import '../../../core/designsystem/colors.dart';
import '../../../core/routes/app_routes.dart';
import '../../../core/widgets/app_showcase.dart';
import '../editor_controller.dart';

class EditorTopBar extends StatelessWidget {
  final EditorController controller;

  const EditorTopBar({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
      decoration: BoxDecoration(
        color: AppColors.surfaceOf(context),
        border: Border(
          bottom: BorderSide(
            color: AppColors.borderSubtleOf(context),
            width: 1,
          ),
        ),
      ),
      child: Column(
        children: [
          // Back < | Site Name & Status | Undo | More | Publish
          Row(
            children: [
              IconButton(
                icon: Icon(
                  LucideIcons.chevronLeft,
                  size: 20,
                  color: AppColors.inkOf(context),
                ),
                style: IconButton.styleFrom(
                  minimumSize: Size.zero,
                  padding: const EdgeInsets.all(4),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  visualDensity: VisualDensity.compact,
                ),
                onPressed: controller.requestExit,
              ),
              const SizedBox(width: 4),
              Expanded(
                child: Obx(
                  () => InkWell(
                    borderRadius: BorderRadius.circular(8),
                    onTap: () => _showEditTitleDialog(context, controller),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(
                        vertical: 2,
                        horizontal: 2,
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Flexible(
                                child: Text(
                                  controller.websiteName.value,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontSize: 14,
                                    fontWeight: FontWeight.w700,
                                    color: AppColors.inkOf(context),
                                    letterSpacing: -0.2,
                                  ),
                                ),
                              ),
                              const SizedBox(width: 3),
                              Icon(
                                LucideIcons.pencil,
                                size: 11,
                                color: AppColors.inkMutedOf(context),
                              ),
                            ],
                          ),
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                controller.isSaving.value
                                    ? LucideIcons.refreshCw
                                    : LucideIcons.check,
                                size: 11,
                                color: controller.isSaving.value
                                    ? const Color(0xFF3B82F6)
                                    : AppColors.inkMutedOf(context),
                              ),
                              const SizedBox(width: 3),
                              Flexible(
                                child: Text(
                                  controller.isSaving.value
                                      ? 'saving'.tr
                                      : 'saved'.tr,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontSize: 11,
                                    color: AppColors.inkMutedOf(context),
                                    fontWeight: FontWeight.w500,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 4),
              EditorUndoButton(controller: controller),
              EditorMoreMenu(controller: controller),
              const SizedBox(width: 4),
              // Black/White Publish Pill
              EditorPublishButton(controller: controller),
            ],
          ),
        ],
      ),
    );
  }
}

class EditorLandscapeTopBar extends StatelessWidget {
  final EditorController controller;

  const EditorLandscapeTopBar({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 48,
      padding: const EdgeInsets.symmetric(horizontal: 8),
      decoration: BoxDecoration(
        color: AppColors.surfaceOf(context),
        border: Border(
          bottom: BorderSide(
            color: AppColors.borderSubtleOf(context),
            width: 1,
          ),
        ),
      ),
      child: Row(
        children: [
          // Back button
          IconButton(
            icon: Icon(
              LucideIcons.chevronLeft,
              size: 20,
              color: AppColors.inkOf(context),
            ),
            style: IconButton.styleFrom(
              minimumSize: const Size(28, 28),
              padding: EdgeInsets.zero,
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              visualDensity: VisualDensity.compact,
            ),
            onPressed: controller.requestExit,
          ),
          const SizedBox(width: 4),
          // Website name & saved status
          Expanded(
            child: InkWell(
              borderRadius: BorderRadius.circular(6),
              onTap: () => _showEditTitleDialog(context, controller),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                child: LayoutBuilder(
                  builder: (context, constraints) {
                    final showStatusText = constraints.maxWidth > 140;
                    return Obx(
                      () => Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Flexible(
                            child: Text(
                              controller.websiteName.value,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                                color: AppColors.inkOf(context),
                                letterSpacing: -0.2,
                              ),
                            ),
                          ),
                          const SizedBox(width: 4),
                          Icon(
                            LucideIcons.pencil,
                            size: 11,
                            color: AppColors.inkMutedOf(context),
                          ),
                          const SizedBox(width: 6),
                          Icon(
                            controller.isSaving.value
                                ? LucideIcons.refreshCw
                                : LucideIcons.check,
                            size: 11,
                            color: controller.isSaving.value
                                ? const Color(0xFF3B82F6)
                                : AppColors.inkMutedOf(context),
                          ),
                          if (showStatusText) ...[
                            const SizedBox(width: 3),
                            Flexible(
                              child: Text(
                                controller.isSaving.value
                                    ? 'saving'.tr
                                    : 'saved'.tr,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontSize: 11,
                                  color: AppColors.inkMutedOf(context),
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ),
                          ],
                        ],
                      ),
                    );
                  },
                ),
              ),
            ),
          ),
          const SizedBox(width: 4),
          EditorUndoButton(controller: controller),
          EditorMoreMenu(controller: controller),
          const SizedBox(width: 4),
          EditorPublishButton(controller: controller, isLandscape: true),
        ],
      ),
    );
  }
}

class EditorPublishButton extends StatelessWidget {
  final EditorController controller;
  final bool isLandscape;

  const EditorPublishButton({
    super.key,
    required this.controller,
    this.isLandscape = false,
  });

  @override
  Widget build(BuildContext context) {
    return AppShowcase.item(
      key: controller.showcasePublishKey,
      title: 'editor_publish_live'.tr,
      description: 'showcase_publish_desc'.tr,
      targetPadding: const EdgeInsets.all(2),
      targetShapeBorder: const StadiumBorder(),
      child: Obx(
        () => ElevatedButton(
          onPressed: controller.isPublishing.value
              ? null
              : controller.publishWebsite,
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.isDark(context)
                ? Colors.white
                : const Color(0xFF0F172A),
            foregroundColor: AppColors.isDark(context)
                ? const Color(0xFF0F172A)
                : Colors.white,
            elevation: 0,
            minimumSize: Size.zero,
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            padding: EdgeInsets.symmetric(
              horizontal: isLandscape ? 8 : 10,
              vertical: isLandscape ? 5 : 6,
            ),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(999),
            ),
          ),
          child: controller.isPublishing.value
              ? SizedBox(
                  width: isLandscape ? 12 : 14,
                  height: isLandscape ? 12 : 14,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: AppColors.isDark(context)
                        ? const Color(0xFF0F172A)
                        : Colors.white,
                  ),
                )
              : ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: isLandscape ? 85 : 75),
                  child: Text(
                    'publish'.tr,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: isLandscape ? 11.5 : 12,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
        ),
      ),
    );
  }
}

void _showEditTitleDialog(BuildContext context, EditorController controller) {
  final textController = TextEditingController(
    text: controller.websiteName.value,
  );
  Get.dialog(
    Dialog(
      insetPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      backgroundColor: AppColors.surfaceOf(context),
      child: Container(
        constraints: const BoxConstraints(maxWidth: 400),
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(
                    LucideIcons.pencil,
                    size: 18,
                    color: Color(0xFF2563EB),
                  ),
                  const SizedBox(width: 8),
                  Text(
                    'editor_edit_title'.tr,
                    style: TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                      color: AppColors.inkOf(context),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              TextField(
                controller: textController,
                autofocus: true,
                style: TextStyle(
                  fontSize: 14,
                  color: AppColors.inkOf(context),
                  fontWeight: FontWeight.w600,
                ),
                decoration: InputDecoration(
                  isDense: true,
                  hintText: 'editor_site_title_hint'.tr,
                  hintStyle: TextStyle(color: AppColors.inkMutedOf(context)),
                  filled: true,
                  fillColor: AppColors.surfaceNeutralOf(context),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(10),
                    borderSide: BorderSide(
                      color: AppColors.borderSubtleOf(context),
                    ),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(10),
                    borderSide: const BorderSide(
                      color: Color(0xFF2563EB),
                      width: 1.5,
                    ),
                  ),
                ),
                onSubmitted: (val) {
                  Get.back();
                  controller.updateWebsiteTitle(val);
                },
              ),
              const SizedBox(height: 18),
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  TextButton(
                    onPressed: () => Get.back(),
                    child: Text(
                      'common_cancel'.tr,
                      style: TextStyle(color: AppColors.inkMutedOf(context)),
                    ),
                  ),
                  const SizedBox(width: 8),
                  ElevatedButton(
                    onPressed: () {
                      Get.back();
                      controller.updateWebsiteTitle(textController.text);
                    },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF2563EB),
                      foregroundColor: Colors.white,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(8),
                      ),
                    ),
                    child: Text('common_save'.tr),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class EditorUndoButton extends StatelessWidget {
  final EditorController controller;

  const EditorUndoButton({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    return Obx(
      () => IconButton(
        icon: const Icon(LucideIcons.undo2, size: 18),
        tooltip: 'editor_undo'.tr,
        visualDensity: VisualDensity.compact,
        color: AppColors.inkOf(context),
        disabledColor: AppColors.inkMutedOf(context).withValues(alpha: 0.4),
        onPressed: controller.canUndo ? controller.undo : null,
      ),
    );
  }
}

/// Everything that is used rarely: redo, device preview, link, rotate, settings.
class EditorMoreMenu extends StatelessWidget {
  final EditorController controller;

  const EditorMoreMenu({super.key, required this.controller});

  void _onSelected(String value) {
    switch (value) {
      case 'redo':
        controller.redo();
      case 'mobile':
        controller.setViewport(ViewportMode.mobile);
      case 'tablet':
        controller.setViewport(ViewportMode.tablet);
      case 'desktop':
        controller.setViewport(ViewportMode.desktop);
      case 'link':
        controller.copyLiveLink();
      case 'rotate':
        controller.toggleLandscape();
      case 'settings':
        controller.setPortrait();
        Get.toNamed(
          AppRoutes.websiteConfig,
          arguments: {'websiteId': controller.websiteId},
        );
    }
  }

  PopupMenuItem<String> _item(
    BuildContext context,
    String value,
    IconData icon,
    String label, {
    bool enabled = true,
    bool selected = false,
  }) {
    return PopupMenuItem<String>(
      value: value,
      enabled: enabled,
      height: 42,
      child: Row(
        children: [
          Icon(icon, size: 16, color: AppColors.inkMutedOf(context)),
          const SizedBox(width: 10),
          Flexible(
            child: Text(
              label,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 13.5,
                fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                color: AppColors.inkOf(context),
              ),
            ),
          ),
          if (selected) ...[
            const SizedBox(width: 8),
            const Icon(LucideIcons.check, size: 14, color: Color(0xFF10B981)),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return PopupMenuButton<String>(
      key: const Key('editor_more_menu'),
      icon: Icon(
        LucideIcons.ellipsisVertical,
        size: 18,
        color: AppColors.inkOf(context),
      ),
      tooltip: 'editor_more'.tr,
      color: AppColors.surfaceOf(context),
      padding: EdgeInsets.zero,
      onSelected: _onSelected,
      itemBuilder: (context) {
        final viewport = controller.viewport.value;
        return [
          _item(
            context,
            'redo',
            LucideIcons.redo2,
            'editor_redo'.tr,
            enabled: controller.canRedo,
          ),
          const PopupMenuDivider(),
          _item(
            context,
            'mobile',
            LucideIcons.smartphone,
            'editor_preview_phone'.tr,
            selected: viewport == ViewportMode.mobile,
          ),
          _item(
            context,
            'tablet',
            LucideIcons.tablet,
            'editor_preview_tablet'.tr,
            selected: viewport == ViewportMode.tablet,
          ),
          _item(
            context,
            'desktop',
            LucideIcons.monitor,
            'editor_preview_desktop'.tr,
            selected: viewport == ViewportMode.desktop,
          ),
          const PopupMenuDivider(),
          _item(context, 'link', LucideIcons.link, 'editor_copy_link'.tr),
          _item(
            context,
            'rotate',
            LucideIcons.rotateCw,
            'editor_rotate_screen'.tr,
          ),
          _item(
            context,
            'settings',
            LucideIcons.settings,
            'editor_website_config'.tr,
          ),
        ];
      },
    );
  }
}
