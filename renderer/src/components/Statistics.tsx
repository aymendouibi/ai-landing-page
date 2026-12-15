import React from 'react';
import { useDefaultAlign } from '../engine/siteStyle';
import { getSectionStyleProps } from '../styles/sectionStyles';

interface StatItem {
  value: string;
  label: string;
}

interface StatisticsProps {
  variant?: string;
  props: {
    items: StatItem[];
  };
  styles?: Record<string, any>;
}

export const Statistics: React.FC<StatisticsProps> = ({ variant, props, styles = {} }) => {
  const { bgClass, textAlign: rawAlign, paddingY } = getSectionStyleProps(styles, props);
  const defaultAlign = useDefaultAlign();
  const textAlign = rawAlign !== 'inherit' ? rawAlign : defaultAlign;
  const items = props.items || [];

  if (variant === 'divided') {
    // Big numbers in the heading font, separated by thin rules.
    return (
      <div className={`section ${bgClass}`} style={{ padding: `${paddingY} 0` }}>
        <div className="container">
          <div className="stats-divided" style={{ textAlign }}>
            {items.map((stat, idx) => (
              <div key={idx} className="stats-divided-item">
                <div className="stats-divided-value">{stat.value}</div>
                <div className="text-body">{stat.label}</div>
              </div>
            ))}
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className={`section ${bgClass}`} style={{ padding: `${paddingY} 0` }}>
      <div className="container">
        <div
          style={{
            display: 'grid',
            gridTemplateColumns: `repeat(auto-fit, minmax(200px, 1fr))`,
            gap: '2rem',
            textAlign,
          }}
        >
          {items.map((stat, idx) => (
            <div key={idx}>
              <div
                className="stat-value"
                style={{
                  fontSize: '3rem',
                  fontWeight: 800,
                  letterSpacing: '-0.03em',
                  lineHeight: 1.1,
                  marginBottom: '0.5rem',
                }}
              >
                {stat.value}
              </div>
              <div className="text-body" style={{ fontWeight: 600, fontSize: '1rem' }}>
                {stat.label}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

