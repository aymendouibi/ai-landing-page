import React from 'react';
import { SectionConfig } from '../types/schema';
import { Hero } from './Hero';
import { Features } from './Features';
import { About } from './About';
import { Statistics } from './Statistics';
import { Testimonials } from './Testimonials';
import { Faq } from './Faq';
import { Cta } from './Cta';
import { Contact } from './Contact';
import { Footer } from './Footer';
import { Products } from './Products';
import { Gallery } from './Gallery';
import { TextSection } from './TextSection';
import { ImageSection } from './ImageSection';

export const COMPONENT_MAP: Record<string, React.FC<any>> = {
  hero: Hero,
  products: Products,
  story: About,
  gallery: Gallery,
  text: TextSection,
  cta: Cta,
  features: Features,
  benefits: Features,
  about: About,
  statistics: Statistics,
  testimonials: Testimonials,
  reviews: Testimonials,
  faq: Faq,
  contact: Contact,
  visit: Contact,
  forms: Contact,
  footer: Footer,
  image: ImageSection,
};

// Content (templates, AI output) sometimes encodes line breaks as <br> tags.
// Text is rendered as plain text, so convert them to newlines; the CSS
// `white-space: pre-line` on headings and copy turns those into real breaks.
const BR_TAG = /<br\s*\/?>/gi;

export const normalizeLineBreaks = <T,>(value: T): T => {
  if (typeof value === 'string') {
    return value.replace(BR_TAG, '\n') as unknown as T;
  }
  if (Array.isArray(value)) {
    return value.map(normalizeLineBreaks) as unknown as T;
  }
  if (value && typeof value === 'object') {
    const out: Record<string, unknown> = {};
    for (const [key, v] of Object.entries(value as Record<string, unknown>)) {
      out[key] = normalizeLineBreaks(v);
    }
    return out as T;
  }
  return value;
};

export const renderComponent = (section: SectionConfig): React.ReactNode => {
  const Component = COMPONENT_MAP[section.component];

  if (!Component) {
    return (
      <div style={{ padding: '3rem 1.5rem', textAlign: 'center', background: '#FEF2F2', color: '#991B1B' }}>
        <strong>Unknown component:</strong> {section.component} ({section.variant})
      </div>
    );
  }

  return (
    <Component
      variant={section.variant}
      props={normalizeLineBreaks(section.props)}
      styles={section.styles || {}}
    />
  );
};
