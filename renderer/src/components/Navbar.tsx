import React, { useState } from 'react';
import { NavigationConfig } from '../types/schema';
import { Menu, X } from 'lucide-react';

interface NavbarProps {
  navigation?: NavigationConfig;
  siteName: string;
  siteUrl?: string;
  subdomain?: string;
  isEditorMode?: boolean;
  onSelect?: (id: string) => void;
  onBrandClick?: () => void;
}

export const Navbar: React.FC<NavbarProps> = ({
  navigation,
  siteName,
  siteUrl,
  subdomain,
  isEditorMode = false,
  onSelect,
  onBrandClick,
}) => {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  if (!navigation) return null;

  const items = navigation.items || [];
  const logo = navigation.logo?.text || siteName;
  const look = getNavLook(navigation.style);
  const brandHref =
    siteUrl ||
    (navigation.logo as any)?.href ||
    (subdomain
      ? `/sites/${subdomain}`
      : siteName
      ? `/sites/${encodeURIComponent(siteName.toLowerCase().replace(/[^a-z0-9]/g, ''))}`
      : '#');

  const handleHeaderClick = () => {
    if (isEditorMode && onSelect) {
      onSelect('sec_navigation');
    }
  };

  const handleBrandClick = (e: React.MouseEvent) => {
    if (isEditorMode) {
      e.preventDefault();
      e.stopPropagation();
      if (onBrandClick) {
        onBrandClick();
      } else if (onSelect) {
        onSelect('sec_navigation');
      }
    }
  };

  return (
    <header
      id="sec_navigation"
      data-section-id="sec_navigation"
      data-component="navigation"
      onClick={handleHeaderClick}
      className={`site-nav nav-${look.name}`}
      style={{
        position: 'sticky',
        top: 0,
        zIndex: 100,
        backgroundColor: look.background,
        backdropFilter: look.name === 'transparent' ? 'blur(8px)' : undefined,
        borderBottom: look.border,
        color: look.text,
        transition: 'background-color 0.2s ease',
        cursor: isEditorMode ? 'pointer' : 'default',
      }}
    >
      <div
        className="container nav-row"
        style={{
          display: 'flex',
          alignItems: 'center',
          justifyContent: look.centered ? 'center' : 'space-between',
          flexDirection: 'row',
          position: 'relative',
          minHeight: look.centered ? '4rem' : '4.5rem',
          gap: '0.75rem',
        }}
      >
        {/* Brand / Logo */}
        <a
          href={brandHref}
          onClick={handleBrandClick}
          style={{
            fontFamily: 'var(--font-heading)',
            fontSize: look.centered ? '1.35rem' : '1.25rem',
            fontWeight: 700,
            letterSpacing: look.centered ? '0.08em' : '-0.01em',
            textTransform: look.centered ? 'uppercase' : 'none',
            color: look.logo,
            display: 'flex',
            alignItems: 'center',
            gap: '0.5rem',
            cursor: 'pointer',
          }}
          title={isEditorMode ? 'Edit website title & logo' : undefined}
        >
          {navigation.logo?.src ? (
            <img src={navigation.logo.src} alt={logo} style={{ height: '2rem' }} />
          ) : (
            <span>{logo}</span>
          )}
        </a>

        {/* Desktop Links */}
        <nav
          style={{
            display: 'none',
            alignItems: 'center',
            gap: '2rem',
          }}
          className="desktop-nav"
        >
          {items.map((item, idx) =>
            item.type === 'button' ? (
              <a
                key={idx}
                href={item.href}
                className="btn btn-primary"
                style={look.onColor ? { backgroundColor: '#FFFFFF', color: look.name === 'dark' ? '#111318' : 'var(--color-primary)', borderColor: '#FFFFFF' } : undefined}
              >
                {item.label}
              </a>
            ) : (
              <a
                key={idx}
                href={item.href}
                style={{
                  fontSize: '0.95rem',
                  fontWeight: 500,
                  color: look.link,
                  transition: 'color 0.15s ease',
                }}
              >
                {item.label}
              </a>
            )
          )}
        </nav>

        {/* Mobile Hamburger Button */}
        <button
          onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
          aria-label="Toggle navigation menu"
          style={{
            display: 'flex',
            background: 'none',
            border: 'none',
            cursor: 'pointer',
            padding: '0.5rem',
            color: look.text,
            ...(look.centered
              ? { position: 'absolute', right: 'var(--section-padding-x, 1.25rem)' }
              : {}),
          }}
          className="mobile-toggle"
        >
          {mobileMenuOpen ? <X size={24} /> : <Menu size={24} />}
        </button>
      </div>

      {/* Mobile Dropdown Menu */}
      {mobileMenuOpen && (
        <div
          style={{
            backgroundColor: 'var(--color-bg)',
            borderBottom: '1px solid rgba(0, 0, 0, 0.08)',
            padding: '1.5rem',
            display: 'flex',
            flexDirection: 'column',
            gap: '1rem',
          }}
        >
          {items.map((item, idx) =>
            item.type === 'button' ? (
              <a
                key={idx}
                href={item.href}
                className="btn btn-primary"
                onClick={() => setMobileMenuOpen(false)}
                style={{ width: '100%' }}
              >
                {item.label}
              </a>
            ) : (
              <a
                key={idx}
                href={item.href}
                onClick={() => setMobileMenuOpen(false)}
                style={{
                  padding: '0.5rem 0',
                  fontSize: '1rem',
                  fontWeight: 500,
                  color: 'var(--color-text-primary)',
                }}
              >
                {item.label}
              </a>
            )
          )}
        </div>
      )}

      <style>{`
        @media (max-width: 767px) {
          .nav-centered .nav-row { justify-content: space-between !important; }
          .nav-centered .mobile-toggle { position: static !important; }
          .nav-centered .nav-row > a { font-size: 1.1rem !important; letter-spacing: 0.05em !important; }
        }
        @media (min-width: 768px) {
          .desktop-nav { display: flex !important; }
          .mobile-toggle { display: none !important; }
          .nav-centered .nav-row { flex-direction: column !important; padding-top: 1rem; padding-bottom: 0.85rem; gap: 0.6rem !important; }
        }
      `}</style>
    </header>
  );
};


export interface NavLook {
  name: 'solid' | 'transparent' | 'minimal' | 'centered' | 'brand' | 'dark';
  background: string;
  border: string;
  text: string;
  link: string;
  logo: string;
  centered: boolean;
  onColor: boolean;
}

/**
 * navigation.style picks the look of the site's top bar, so sites made from
 * different templates don't all share one header. Mirrored in the backend
 * WebsiteCompilerService (header class nav-*).
 */
export function getNavLook(style?: string): NavLook {
  const base = {
    border: '1px solid rgba(0, 0, 0, 0.06)',
    text: 'var(--color-text-primary)',
    link: 'var(--color-text-secondary)',
    logo: 'var(--color-primary)',
    centered: false,
    onColor: false,
  };
  switch (style) {
    case 'transparent':
      return { ...base, name: 'transparent', background: 'rgba(255, 255, 255, 0.92)' };
    case 'minimal':
      return { ...base, name: 'minimal', background: 'var(--color-bg)', border: 'none', logo: 'var(--color-text-primary)' };
    case 'centered':
      return { ...base, name: 'centered', background: 'var(--color-bg)', logo: 'var(--color-text-primary)', centered: true };
    case 'brand':
      return {
        ...base,
        name: 'brand',
        background: 'var(--color-primary)',
        border: 'none',
        text: 'var(--color-text-inverse)',
        link: 'var(--color-text-inverse)',
        logo: 'var(--color-text-inverse)',
        onColor: true,
      };
    case 'dark':
      return {
        ...base,
        name: 'dark',
        background: '#111318',
        border: 'none',
        text: '#FFFFFF',
        link: 'rgba(255, 255, 255, 0.78)',
        logo: '#FFFFFF',
        onColor: true,
      };
    default:
      return { ...base, name: 'solid', background: 'var(--color-bg)' };
  }
}
