export type NavLink = { label: string; href: string };

export type NavGroup = { title?: string | null; links: NavLink[] };

export type NavPromo = {
	title: string | null;
	text: string | null;
	cta: string | null;
	href: string;
};

export type NavItem = {
	label: string;
	href: string;
	groups?: NavGroup[];
	promo?: NavPromo | null;
};

/** Shape of `GET /api/site` from the Laravel backend. */
export type SiteContent = {
	nav: NavItem[];
	topBar: string[];
};
