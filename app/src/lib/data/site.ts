import { navItems } from './nav';
import { content } from '#lib/i18n';
import type { SiteContent } from '#lib/types/site';

export const defaultTopBarMessages = content.topBar;

export const fallbackSiteContent: SiteContent = {
	nav: navItems,
	topBar: defaultTopBarMessages
};
