import { navItems } from './nav';
import type { SiteContent } from '#lib/types/site';

export const defaultTopBarMessages = [
	'<strong>خصم 15%</strong> على <a href="#">مختارات طلاب العلم</a> هذا الأسبوع',
	'<a href="#">للبائعين</a>: <strong>افتح متجرك</strong> اليوم على كتابك'
];

export const fallbackSiteContent: SiteContent = {
	nav: navItems,
	topBar: defaultTopBarMessages
};
