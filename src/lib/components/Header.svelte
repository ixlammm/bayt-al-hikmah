<script lang="ts">
	import User from '@lucide/svelte/icons/user';
	import ShoppingCart from '@lucide/svelte/icons/shopping-cart';
	import BookOpen from '@lucide/svelte/icons/book-open';
	import Store from '@lucide/svelte/icons/store';
	import Globe from '@lucide/svelte/icons/globe';
	import SearchBar from './SearchBar.svelte';
	import NavMenu from './NavMenu.svelte';
	import MobileMenu from './MobileMenu.svelte';
	import MissionDialog from './MissionDialog.svelte';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';
	import type { SessionHint } from '#lib/auth/session-hint';
	import type { NavItem } from '#lib/types/site';

	let { navItems, sessionHint = null }: { navItems: NavItem[]; sessionHint?: SessionHint | null } =
		$props();

	// Before Firebase resolves, render the cached hint so the server HTML and the
	// first client render already show the account/store name.
	let signedIn = $derived(session.signedIn || (!session.ready && sessionHint?.signedIn === true));
	let displayName = $derived(
		session.ready ? session.displayName : sessionHint?.name || session.displayName
	);
</script>

<header class="sticky top-0 z-30 border-b border-gray-200 bg-white font-sans">
	<div class="relative border-b border-gray-200">
		<nav aria-label={t('header.nav')} class="mx-auto flex max-w-[96rem] flex-col px-4 sm:px-6 lg:px-8">
			<div class="mx-auto mb-1 flex h-16 w-full max-w-7xl items-center justify-between lg:mb-0">
				<div class="flex min-w-0 shrink lg:basis-1/3">
					<a href="/" class="flex items-center gap-2 text-primary-deep">
						<BookOpen class="h-8 w-8 lg:h-9 lg:w-9" strokeWidth={1.7} />
						<span class="font-serif text-2xl leading-none font-bold lg:text-[28px]">{t('brand')}</span>
					</a>
				</div>

				<div class="ms-4 hidden grow lg:ms-0 lg:flex lg:basis-1/3 lg:justify-center">
					<SearchBar />
				</div>

				<div class="flex items-center justify-end lg:basis-1/3">
					<div class="flex items-center justify-end gap-4 lg:gap-6">
						<a
							href="/stores"
							class="hidden shrink-0 items-center gap-1 self-center font-serif text-sm font-bold whitespace-nowrap text-[#333] lg:flex"
						>
							<Store class="h-6 w-6" strokeWidth={1.7} />
							{t('header.browseStores')}
						</a>
						{#if signedIn}
							<a
								href="/account"
								class="flex min-w-0 shrink items-center gap-1 self-center"
								aria-label={t('header.account')}
							>
								<User class="h-6 w-6 shrink-0 text-[#333]" strokeWidth={1.667} />
								<span
									class="hidden max-w-32 truncate font-serif text-sm font-bold whitespace-nowrap text-[#333] lg:inline"
								>
									{displayName || t('header.account')}
								</span>
							</a>
						{:else}
							<a href="/login" class="flex shrink-0 items-center gap-1 self-center">
								<User class="h-6 w-6 text-[#333]" strokeWidth={1.667} />
								<span class="sr-only lg:not-sr-only lg:font-serif lg:text-sm lg:font-bold lg:whitespace-nowrap lg:text-[#333]">
									{t('header.signIn')}
								</span>
							</a>
						{/if}
						<a href="#" class="hidden shrink-0 items-center text-[#333] xl:flex" aria-label={t('header.languageRegion')}>
							<Globe class="h-5 w-5" strokeWidth={1.8} />
						</a>
						<a href="#" class="relative flex shrink-0 items-center" aria-label={t('header.cart')}>
							<ShoppingCart class="h-6 w-6 text-[#333]" strokeWidth={2} />
						</a>
						<MobileMenu items={navItems} />
					</div>
				</div>
			</div>

			<div class="pb-3 lg:hidden">
				<SearchBar mobile />
			</div>

			<div class="hidden h-12 items-center justify-center xl:flex">
				<NavMenu items={navItems} />
			</div>
		</nav>
		<MissionDialog />
	</div>
</header>
