import React from 'react';
import { useDefaultAlign } from '../engine/siteStyle';
import { getSectionStyleProps, getHeadlineStyle } from '../styles/sectionStyles';

interface ProductItem {
  name: string;
  price?: string;
  description?: string;
  image?: string;
}

interface ProductsProps {
  variant?: string;
  props: {
    title?: string;
    subtitle?: string;
    headlineSize?: string;
    items?: ProductItem[];
  };
  styles?: Record<string, any>;
}

export const Products: React.FC<ProductsProps> = ({ variant, props, styles = {} }) => {
  const { bgClass, textAlign: rawAlign } = getSectionStyleProps(styles, props);
  const defaultAlign = useDefaultAlign();
  const textAlign = rawAlign !== 'inherit' ? rawAlign : defaultAlign;
  const headerMargin =
    textAlign === 'left'
      ? '0 auto 2.5rem 0'
      : textAlign === 'right'
      ? '0 0 2.5rem auto'
      : '0 auto 2.5rem auto';
  const defaultItems: ProductItem[] = [
    {
      name: 'Ethiopia Yirgacheffe',
      price: '$18.00',
      description: 'Floral jasmine, bergamot, and sweet peach notes with crisp acidity.',
      image: 'https://images.unsplash.com/photo-1559056199-641a0ac8b55e?auto=format&fit=crop&w=400&q=80',
    },
    {
      name: 'Colombia Huila Reserve',
      price: '$17.50',
      description: 'Milk chocolate, caramel, and bright red apple with a silky finish.',
      image: 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=400&q=80',
    },
    {
      name: 'Guatemala Antigua',
      price: '$19.00',
      description: 'Rich dark cocoa, toasted hazelnut, and sweet brown sugar aroma.',
      image: 'https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=400&q=80',
    },
  ];

  const items = props.items && props.items.length > 0 ? props.items : defaultItems;

  return (
    <div className={`section ${bgClass}`}>
      <div className="container">
        {(props.title || props.subtitle) && (
          <div style={{ textAlign, marginBottom: '2.5rem', margin: headerMargin }}>
            {props.title && (
              <h2
                className="text-h2"
                style={{ marginBottom: '0.75rem', ...getHeadlineStyle(props.headlineSize, 'h2') }}
              >
                {props.title}
              </h2>
            )}
            {props.subtitle && (
              <p
                className="text-lead"
                style={{ maxWidth: '600px', margin: textAlign === 'center' ? '0 auto' : undefined }}
              >
                {props.subtitle}
              </p>
            )}
          </div>
        )}
        {variant === 'menu' ? (
          // Price list: name, dotted leader, price. Suits menus and service lists.
          <div className="menu-list">
            {items.map((item, idx) => (
              <div key={idx} className="menu-item">
                <div className="menu-item-head">
                  <h3>{item.name}</h3>
                  <span className="menu-item-dots" />
                  {item.price && <span className="menu-item-price">{item.price}</span>}
                </div>
                {item.description && <p>{item.description}</p>}
              </div>
            ))}
          </div>
        ) : (
          <div
            style={{
              display: 'grid',
              gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))',
              gap: '1.5rem',
            }}
          >
            {items.map((item, idx) => (
              <div
                key={idx}
                className="card"
                style={{ padding: 0, overflow: 'hidden', display: 'flex', flexDirection: 'column', textAlign: 'left' }}
              >
                {item.image && (
                  <div style={{ height: '180px', overflow: 'hidden' }}>
                    <img
                      src={item.image}
                      alt={item.name}
                      style={{ width: '100%', height: '100%', objectFit: 'cover' }}
                    />
                  </div>
                )}
                <div style={{ padding: '1.25rem', display: 'flex', flexDirection: 'column', flex: 1 }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: '0.75rem', marginBottom: '0.5rem' }}>
                    <h3 style={{ fontSize: '1.1rem', fontWeight: 600 }}>{item.name}</h3>
                    {item.price && <span style={{ fontWeight: 700, color: 'var(--color-primary)', whiteSpace: 'nowrap' }}>{item.price}</span>}
                  </div>
                  {item.description && (
                    <p className="text-body" style={{ fontSize: '0.9rem', lineHeight: 1.5 }}>
                      {item.description}
                    </p>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
};

