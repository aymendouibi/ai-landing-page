import { describe, it, expect } from 'vitest';
import { generateCssVariables, generateGoogleFontsUrl, getGoogleFontsForDocument } from '../engine/theme';
import { compileStaticHtml } from '../engine/compiler';
import { COMPONENT_MAP } from '../components/ComponentRegistry';
import { WebsiteDocument } from '../types/schema';

describe('Website Renderer Engine', () => {
  const mockDoc: WebsiteDocument = {
    schema_version: 1,
    site: {
      name: 'Test Venture',
      theme: {
        colors: {
          primary: '#1D4ED8',
          secondary: '#7C3AED',
          accent: '#10B981',
          background: '#FFFFFF',
          surface: '#F1F5F9',
          text: {
            primary: '#0F172A',
            secondary: '#64748B',
            inverse: '#FFFFFF',
          },
        },
        typography: {
          headingFamily: 'Plus Jakarta Sans',
          bodyFamily: 'Inter',
        },
        spacing: {
          containerMaxWidth: '1280px',
        },
      },
    },
    pages: [
      {
        id: 'p_home',
        slug: '/',
        title: 'Home Page',
        sections: [
          {
            id: 'sec_1',
            component: 'hero',
            variant: 'centered',
            order: 0,
            props: { headline: 'Test Headline' },
          },
        ],
      },
    ],
  };

  it('generates accurate CSS variables from theme tokens', () => {
    const vars = generateCssVariables(mockDoc.site.theme);
    expect(vars['--color-primary']).toBe('#1D4ED8');
    expect(vars['--color-bg']).toBe('#FFFFFF');
    expect(vars['--container-max-w']).toBe('1280px');
    expect(vars['--font-heading']).toContain('Plus Jakarta Sans');
  });

  it('generates valid Google Fonts URL', () => {
    const url = generateGoogleFontsUrl(['Inter', 'Plus Jakarta Sans']);
    expect(url).toContain('https://fonts.googleapis.com/css2?');
    expect(url).toContain('family=Inter');
    expect(url).toContain('family=Plus%20Jakarta%20Sans');
  });

  it('extracts Google Fonts directly from document typography if settings are empty', () => {
    const docWithoutSettingsFonts: WebsiteDocument = {
      ...mockDoc,
      site: {
        ...mockDoc.site,
        settings: {},
        theme: {
          ...mockDoc.site.theme,
          typography: {
            headingFamily: 'Cinzel',
            bodyFamily: 'Space Mono',
          },
        },
      },
    };
    const fonts = getGoogleFontsForDocument(docWithoutSettingsFonts);
    expect(fonts).toContain('Cinzel');
    expect(fonts).toContain('Space Mono');
    const url = generateGoogleFontsUrl(fonts);
    expect(url).toContain('family=Cinzel');
    expect(url).toContain('family=Space%20Mono');
  });

  it('compiles standalone production-ready static HTML', () => {
    const html = compileStaticHtml(mockDoc);
    expect(html).toContain('<!DOCTYPE html>');
    expect(html).toContain('Test Venture');
    expect(html).toContain('Test Headline');
    expect(html).toContain('--color-primary: #1D4ED8;');
  });

  it('has component mappings for all core categories', () => {
    const expected = ['hero', 'features', 'about', 'statistics', 'testimonials', 'faq', 'cta', 'contact', 'footer'];
    for (const cat of expected) {
      expect(COMPONENT_MAP[cat]).toBeDefined();
    }
  });
});


describe('normalizeLineBreaks', () => {
  it('turns <br> tags in nested props into newlines', async () => {
    const { normalizeLineBreaks } = await import('../components/ComponentRegistry');
    const props = {
      headline: 'Wood-fired craft.<br>Seasonal reverence.',
      items: [{ title: 'A<br/>B', count: 3 }, 'C<BR />D'],
      image: { src: 'x.png' },
    };
    expect(normalizeLineBreaks(props)).toEqual({
      headline: 'Wood-fired craft.\nSeasonal reverence.',
      items: [{ title: 'A\nB', count: 3 }, 'C\nD'],
      image: { src: 'x.png' },
    });
    expect(props.headline).toContain('<br>');
  });
});
