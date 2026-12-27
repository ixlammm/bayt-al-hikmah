import { content } from '#lib/i18n';

export type { NavGroup, NavItem, NavLink, NavPromo } from '#lib/types/site';

/**
 * Fallback content used when the Laravel API is unreachable (for example when
 * only the frontend is running). The live content is managed in the admin panel;
 * the fallback strings themselves live in the locale dictionary.
 */
export const navItems = content.nav;

export const footerColumns: { title: string; links: string[] }[] = content.footer.columns;
