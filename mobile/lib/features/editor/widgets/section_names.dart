import 'package:get/get.dart';

/// The name a user sees for a section, in their language. Components have
/// developer names ("hero", "cta", "visit") that mean little to most people.
String sectionDisplayName(String component) {
  switch (component.toLowerCase()) {
    case 'hero':
      return 'section_hero'.tr;
    case 'products':
    case 'store':
    case 'product_grid':
      return 'section_products'.tr;
    case 'pricing':
    case 'pricing_grid':
      return 'section_pricing'.tr;
    case 'story':
    case 'about':
      return 'section_story'.tr;
    case 'gallery':
      return 'section_gallery'.tr;
    case 'text':
      return 'section_text'.tr;
    case 'cta':
      return 'section_cta'.tr;
    case 'visit':
    case 'contact':
      return 'section_visit'.tr;
    case 'image':
      return 'section_image'.tr;
    case 'features':
    case 'benefits':
      return 'section_features'.tr;
    case 'faq':
      return 'section_faq'.tr;
    case 'testimonials':
    case 'reviews':
      return 'section_testimonials'.tr;
    case 'statistics':
    case 'metrics':
      return 'section_statistics'.tr;
    case 'navigation':
      return 'layer_navigation'.tr;
    case 'footer':
      return 'layer_footer'.tr;
    default:
      return component.capitalizeFirst ?? component;
  }
}
