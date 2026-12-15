import { createContext, useContext } from 'react';
import { ThemeConfig } from '../types/schema';

/**
 * Site-wide look that is not colour or font: how cards are drawn and whether
 * section headings sit centered or on the left. Templates set it in
 * theme.style so each one reads as its own design. Mirrored in the backend
 * WebsiteCompilerService (body classes cards-* / align-*).
 */
export type CardStyle = 'shadow' | 'outline' | 'flat' | 'none';
export type SiteAlign = 'center' | 'left';

export interface SiteStyle {
  cards: CardStyle;
  align: SiteAlign;
}

const CARD_STYLES: CardStyle[] = ['shadow', 'outline', 'flat', 'none'];

export function getSiteStyle(theme?: ThemeConfig): SiteStyle {
  const style = (theme as any)?.style || {};
  return {
    cards: CARD_STYLES.includes(style.cards) ? style.cards : 'shadow',
    align: style.align === 'left' ? 'left' : 'center',
  };
}

export const SiteStyleContext = createContext<SiteStyle>({ cards: 'shadow', align: 'center' });

export const useDefaultAlign = (): SiteAlign => useContext(SiteStyleContext).align;
