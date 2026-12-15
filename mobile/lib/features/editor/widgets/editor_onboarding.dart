import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import '../../../core/designsystem/colors.dart';
import '../editor_controller.dart';

// The main action is inverted against the surface (dark on light, light on
// dark), matching the editor's Publish pill.
Color _primaryBg(BuildContext context) =>
    AppColors.isDark(context) ? Colors.white : const Color(0xFF0F172A);
Color _primaryFg(BuildContext context) =>
    AppColors.isDark(context) ? const Color(0xFF0F172A) : Colors.white;

/// Shown over the canvas right after AI generation. Tells the user the site is
/// ready and gives them the three things they can do next, with publishing as
/// the main action, instead of dropping them into a full editor with no
/// direction.
class EditorWelcomeCard extends StatelessWidget {
  final EditorController controller;

  const EditorWelcomeCard({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    final ink = AppColors.inkOf(context);
    final muted = AppColors.inkMutedOf(context);

    return Material(
      color: Colors.transparent,
      child: Container(
        constraints: const BoxConstraints(maxWidth: 420),
        padding: const EdgeInsets.fromLTRB(18, 14, 10, 16),
        decoration: BoxDecoration(
          color: AppColors.surfaceOf(context),
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: AppColors.borderSubtleOf(context)),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(
                alpha: AppColors.isDark(context) ? 0.35 : 0.12,
              ),
              blurRadius: 24,
              offset: const Offset(0, 8),
            ),
          ],
        ),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(
                    LucideIcons.partyPopper,
                    size: 18,
                    color: Color(0xFF10B981),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'editor_welcome_title'.tr,
                      style: TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                        color: ink,
                      ),
                    ),
                  ),
                  IconButton(
                    key: const Key('editor_welcome_close'),
                    icon: Icon(LucideIcons.x, size: 16, color: muted),
                    visualDensity: VisualDensity.compact,
                    tooltip: 'common_dismiss'.tr,
                    onPressed: controller.dismissWelcomeCard,
                  ),
                ],
              ),
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: Text(
                  'editor_welcome_desc'.tr,
                  style: TextStyle(fontSize: 13, color: muted, height: 1.35),
                ),
              ),
              const SizedBox(height: 10),
              _Step(
                icon: LucideIcons.mousePointerClick,
                label: 'editor_welcome_step_tap'.tr,
                onTap: controller.dismissWelcomeCard,
              ),
              _Step(
                icon: LucideIcons.sparkles,
                label: 'editor_welcome_step_ai'.tr,
                onTap: () {
                  controller.dismissWelcomeCard();
                  controller.openAskAiSheet();
                },
              ),
              _Step(
                icon: LucideIcons.palette,
                label: 'editor_welcome_step_design'.tr,
                onTap: () {
                  controller.dismissWelcomeCard();
                  controller.openTab(3);
                },
              ),
              const SizedBox(height: 12),
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: controller.dismissWelcomeCard,
                        style: OutlinedButton.styleFrom(
                          foregroundColor: ink,
                          side: BorderSide(
                            color: AppColors.borderSubtleOf(context),
                          ),
                          shape: const StadiumBorder(),
                          padding: const EdgeInsets.symmetric(vertical: 12),
                        ),
                        child: Text(
                          'editor_welcome_start_editing'.tr,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Obx(
                        () => ElevatedButton.icon(
                          onPressed: controller.isPublishing.value
                              ? null
                              : controller.publishWebsite,
                          icon: const Icon(LucideIcons.rocket, size: 15),
                          label: Text(
                            'editor_publish_now'.tr,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: _primaryBg(context),
                            foregroundColor: _primaryFg(context),
                            shape: const StadiumBorder(),
                            padding: const EdgeInsets.symmetric(vertical: 12),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Step extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _Step({required this.icon, required this.label, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 7),
        child: Row(
          children: [
            Container(
              width: 28,
              height: 28,
              decoration: BoxDecoration(
                color: AppColors.surfaceNeutralOf(context),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, size: 14, color: AppColors.inkOf(context)),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w500,
                  color: AppColors.inkOf(context),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Asked when leaving the editor while the site has never been published.
/// Pops with 'publish', 'leave', or null (keep editing).
class EditorExitPrompt extends StatelessWidget {
  const EditorExitPrompt({super.key});

  @override
  Widget build(BuildContext context) {
    final ink = AppColors.inkOf(context);
    final muted = AppColors.inkMutedOf(context);

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceOf(context),
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(22, 10, 22, 18),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 36,
                height: 4,
                margin: const EdgeInsets.only(bottom: 14),
                decoration: BoxDecoration(
                  color: AppColors.surfaceMutedOf(context),
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              Text(
                'editor_exit_title'.tr,
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w700,
                  color: ink,
                ),
              ),
              const SizedBox(height: 6),
              Text(
                'editor_exit_desc'.tr,
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 13.5, color: muted, height: 1.4),
              ),
              const SizedBox(height: 18),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  key: const Key('editor_exit_publish'),
                  onPressed: () => Get.back(result: 'publish'),
                  icon: const Icon(LucideIcons.rocket, size: 16),
                  label: Text('editor_publish_now'.tr),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _primaryBg(context),
                    foregroundColor: _primaryFg(context),
                    shape: const StadiumBorder(),
                    padding: const EdgeInsets.symmetric(vertical: 14),
                  ),
                ),
              ),
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton(
                  key: const Key('editor_exit_keep_editing'),
                  onPressed: () => Get.back(),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: ink,
                    side: BorderSide(color: AppColors.borderSubtleOf(context)),
                    shape: const StadiumBorder(),
                    padding: const EdgeInsets.symmetric(vertical: 14),
                  ),
                  child: Text('editor_exit_keep_editing'.tr),
                ),
              ),
              TextButton(
                key: const Key('editor_exit_leave'),
                onPressed: () => Get.back(result: 'leave'),
                child: Text(
                  'editor_exit_leave'.tr,
                  style: TextStyle(color: muted),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
