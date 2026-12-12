import React from 'react';
import { Link } from '@inertiajs/react';

function normalizeLabel(rawLabel) {
  const text = String(rawLabel ?? '')
    .replace(/<[^>]*>/g, '')
    .replace(/&hellip;/gi, '...')
    .trim();

  if (/laquo|previous|anterior/i.test(text)) {
    return 'Anterior';
  }
  if (/raquo|next|siguiente/i.test(text)) {
    return 'Siguiente';
  }

  return text
    .replace(/&laquo;/gi, '')
    .replace(/&raquo;/gi, '')
    .replace(/&amp;/gi, '&')
    .trim();
}

export default function Pagination({
  links = [],
  from = 0,
  to = 0,
  total = 0,
  label = 'registros',
  onNavigate = null,
}) {
  if (!links || links.length <= 3) {
    return null;
  }

  return (
    <div className="px-6 py-4 border-t border-[var(--border-color-light)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <span className="text-xs text-[var(--text-muted)]">
        Mostrando {from || 0} a {to || 0} de {total || 0} {label}
      </span>

      <div className="flex flex-wrap gap-1">
        {links.map((link, idx) => {
          const cleanText = normalizeLabel(link.label);
          const baseClasses = `px-3 py-1.5 text-xs font-medium rounded-[var(--radius-sm)] transition ${
            link.active
              ? 'bg-[var(--color-primary)] text-white border border-[var(--color-primary)]'
              : link.url
              ? 'bg-white text-[var(--text-main)] border border-[var(--border-color-dark)] hover:bg-gray-50'
              : 'bg-white/60 text-gray-300 border border-[var(--border-color-light)] pointer-events-none cursor-not-allowed'
          }`;

          if (!link.url) {
            return (
              <span key={idx} className={baseClasses} aria-disabled="true">
                {cleanText}
              </span>
            );
          }

          if (onNavigate) {
            return (
              <button
                key={idx}
                type="button"
                disabled={link.active}
                onClick={() => onNavigate(link.url)}
                className={`${baseClasses} cursor-pointer`}
              >
                {cleanText}
              </button>
            );
          }

          return (
            <Link key={idx} href={link.url} preserveScroll className={baseClasses}>
              {cleanText}
            </Link>
          );
        })}
      </div>
    </div>
  );
}
