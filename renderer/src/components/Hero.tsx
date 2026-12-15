import React from 'react';
import { ArrowRight } from 'lucide-react';
import { getSectionStyleProps, getHeadlineStyle } from '../styles/sectionStyles';

interface HeroProps {
  variant?: string;
  props: {
    headline: string;
    subheadline?: string;
    ctaText?: string;
    ctaLink?: string;
    secondaryCtaText?: string;
    secondaryCtaLink?: string;
    headlineSize?: string;
    image?: {
      src: string;
      alt?: string;
    };
  };
  styles?: Record<string, any>;
}

export const Hero: React.FC<HeroProps> = ({ variant = 'centered', props, styles = {} }) => {
  const isReverse = variant === 'split_reverse';
  const isSplit = variant === 'split_image' || isReverse;
  const isMinimal = variant === 'minimal';
  const imageSrc =
    typeof props.image === 'string' ? (props.image as string) : props.image?.src || (props.image as any)?.url;
  const { bgClass, textAlign: rawAlign } = getSectionStyleProps(styles, props);
  const textAlign = rawAlign !== 'inherit' ? rawAlign : isSplit ? 'left' : 'center';
  const alignJustify =
    textAlign === 'center' ? 'center' : textAlign === 'right' ? 'flex-end' : 'flex-start';

  // Full-bleed: the photo fills the section, text sits on a dark fade.
  if (variant === 'fullbleed' && imageSrc) {
    const align = rawAlign !== 'inherit' ? rawAlign : 'left';
    return (
      <div
        className="hero-fullbleed"
        role="img"
        aria-label={(typeof props.image === 'object' && props.image?.alt) || props.headline}
        style={{ backgroundImage: `url("${imageSrc.replace(/"/g, '%22')}")` }}
      >
        <div className="container" style={{ textAlign: align }}>
          <h1
            className="text-h1"
            style={{ marginBottom: '1.25rem', maxWidth: '820px', ...getHeadlineStyle(props.headlineSize, 'h1') }}
          >
            {props.headline}
          </h1>
          {props.subheadline && (
            <p className="text-lead" style={{ marginBottom: '2rem' }}>
              {props.subheadline}
            </p>
          )}
          <div style={{ display: 'flex', gap: '1rem', flexWrap: 'wrap', justifyContent: align === 'center' ? 'center' : 'flex-start' }}>
            {props.ctaText && (
              <a href={props.ctaLink || '#'} className="btn btn-primary">
                {props.ctaText} <ArrowRight size={18} />
              </a>
            )}
            {props.secondaryCtaText && (
              <a href={props.secondaryCtaLink || '#'} className="btn btn-secondary">
                {props.secondaryCtaText}
              </a>
            )}
          </div>
        </div>
      </div>
    );
  }

  if (isSplit) {
    return (
      <div className={`section ${bgClass}`} style={{ overflow: 'hidden' }}>
        <div className="container">
          <div
            style={{
              display: 'grid',
              gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))',
              gap: '3.5rem',
              alignItems: 'center',
            }}
          >
            <div style={{ textAlign }}>
              <h1
                className="text-h1"
                style={{ marginBottom: '1.5rem', ...getHeadlineStyle(props.headlineSize, 'h1') }}
              >
                {props.headline}
              </h1>
              {props.subheadline && (
                <p className="text-lead" style={{ marginBottom: '2.5rem' }}>
                  {props.subheadline}
                </p>
              )}
              <div style={{ display: 'flex', gap: '1rem', flexWrap: 'wrap', justifyContent: alignJustify }}>
                {props.ctaText && (
                  <a href={props.ctaLink || '#'} className="btn btn-primary">
                    {props.ctaText} <ArrowRight size={18} />
                  </a>
                )}
                {props.secondaryCtaText && (
                  <a href={props.secondaryCtaLink || '#'} className="btn btn-secondary">
                    {props.secondaryCtaText}
                  </a>
                )}
              </div>
            </div>

            <div style={isReverse ? { order: -1 } : undefined}>
              <img
                src={
                  imageSrc ||
                  'https://images.unsplash.com/photo-1551434678-e076c223a692?auto=format&fit=crop&w=800&q=80'
                }
                alt={props.image?.alt || props.headline}
                style={{
                  width: '100%',
                  borderRadius: 'var(--radius-lg)',
                  boxShadow:
                    '0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1)',
                  objectFit: 'cover',
                  maxHeight: '480px',
                }}
              />
            </div>
          </div>
        </div>
      </div>
    );
  }

  // Centered or Minimal Variant
  const subheadlineMargin =
    textAlign === 'center'
      ? '0 auto 2.5rem auto'
      : textAlign === 'right'
      ? '0 0 2.5rem auto'
      : '0 auto 2.5rem 0';

  return (
    <div className={`section ${bgClass}`}>
      <div
        className="container"
        style={{
          textAlign,
          maxWidth: isMinimal ? '760px' : '880px',
          margin: textAlign === 'center' ? '0 auto' : textAlign === 'right' ? '0 0 0 auto' : '0 auto 0 0',
        }}
      >
        <h1
          className="text-h1"
          style={{ marginBottom: '1.5rem', ...getHeadlineStyle(props.headlineSize, 'h1') }}
        >
          {props.headline}
        </h1>
        {props.subheadline && (
          <p className="text-lead" style={{ marginBottom: '2.5rem', margin: subheadlineMargin }}>
            {props.subheadline}
          </p>
        )}
        {(props.ctaText || props.secondaryCtaText) && (
          <div style={{ display: 'flex', gap: '1rem', justifyContent: alignJustify, flexWrap: 'wrap' }}>
            {props.ctaText && (
              <a href={props.ctaLink || '#'} className="btn btn-primary">
                {props.ctaText} <ArrowRight size={18} />
              </a>
            )}
            {props.secondaryCtaText && (
              <a href={props.secondaryCtaLink || '#'} className="btn btn-secondary">
                {props.secondaryCtaText}
              </a>
            )}
          </div>
        )}
        {props.image && (
          <div style={{ marginTop: '2.5rem' }}>
            <img
              src={
                typeof props.image === 'string'
                  ? props.image
                  : props.image.src ||
                    (props.image as any).url ||
                    'https://images.unsplash.com/photo-1551434678-e076c223a692?auto=format&fit=crop&w=800&q=80'
              }
              alt={
                typeof props.image === 'string'
                  ? props.headline
                  : props.image.alt || props.headline
              }
              key={
                typeof props.image === 'string'
                  ? props.image
                  : props.image.src || (props.image as any).url
              }
              style={{
                width: '100%',
                maxHeight: '440px',
                objectFit: 'cover',
                borderRadius: 'var(--radius-lg)',
                boxShadow:
                  '0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1)',
                display: 'block',
                margin: '0 auto',
              }}
            />
          </div>
        )}
      </div>
    </div>
  );
};

