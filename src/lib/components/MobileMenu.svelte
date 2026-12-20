<script lang="ts">
	import { Dialog, Accordion } from 'bits-ui';
	import MenuIcon from '@lucide/svelte/icons/menu';
	import X from '@lucide/svelte/icons/x';
	import Plus from '@lucide/svelte/icons/plus';
	import Minus from '@lucide/svelte/icons/minus';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import BookOpen from '@lucide/svelte/icons/book-open';
	import Store from '@lucide/svelte/icons/store';
	import type { NavItem } from '#lib/types/site';
	import SearchBar from './SearchBar.svelte';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';

	let { items }: { items: NavItem[] } = $props();

	let open = $state(false);
</script>

<Dialog.Root bind:open>
	<Dialog.Trigger
		class="-m-2 flex shrink-0 items-center justify-center p-2 text-[#333] xl:hidden"
		aria-label={t('mobileMenu.open')}
	>
		<MenuIcon class="h-6 w-6" strokeWidth={2} />
	</Dialog.Trigger>
	<Dialog.Portal>
		<Dialog.Overlay class="fixed inset-0 z-40 bg-black/20" />
		<Dialog.Content class="fixed inset-0 z-50 flex flex-col overflow-hidden bg-white outline-none" aria-label={t('mobileMenu.title')}>
			<div class="flex h-16 shrink-0 items-center justify-between border-b border-gray-100 bg-white px-4 sm:px-6">
				<a href="/" class="flex items-center gap-2 text-primary-deep">
					<BookOpen class="h-7 w-7" strokeWidth={1.7} />
					<span class="font-serif text-2xl leading-none font-bold">{t('brand')}</span>
				</a>
				<Dialog.Close class="-m-2 flex items-center justify-center p-2 text-[#333]">
					<span class="sr-only">{t('mobileMenu.close')}</span>
					<X class="-m-2 h-10 w-10 stroke-[1.2]" strokeWidth={2} />
				</Dialog.Close>
			</div>

			<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
				<div class="px-4 pt-3 pb-1">
					<SearchBar mobile />
				</div>

				<nav class="flex-1 px-4" aria-label={t('mobileMenu.nav')}>
					<ul class="mt-0.5 flex flex-col divide-y-[0.5px] divide-[#faf6ef]">
						{#each items as item}
							<li>
								{#if item.groups?.length}
									<Accordion.Root type="single" class="group/l1">
										<Accordion.Item value={item.label}>
											<Accordion.Header>
												<Accordion.Trigger
													class="group flex w-full cursor-pointer list-none items-center justify-between py-3 text-start"
												>
													<span class="font-serif text-base font-bold text-[#333]">
														{item.label}
													</span>
													<span
														class="flex h-5 w-5 items-center justify-center rounded bg-[#faf6ef] p-0.5 text-[#333]"
													>
														<Plus class="h-4 w-4 group-data-[state=open]:hidden" strokeWidth={3} />
														<Minus class="hidden h-4 w-4 group-data-[state=open]:block" strokeWidth={3} />
													</span>
												</Accordion.Trigger>
											</Accordion.Header>
											<Accordion.Content class="overflow-hidden">
												<ul class="flex flex-col pb-2">
													{#each item.groups as group}
														{#if group.title}
															<li class="mt-2 px-2 text-xs font-bold text-gray-500">
																{group.title}
															</li>
														{/if}
														{#each group.links as link}
															<li>
																<a
																	href={link.href}
																	class="block px-2 py-2 text-sm leading-relaxed text-[#333] hover:text-primary"
																	onclick={() => (open = false)}
																>
																	{link.label}
																</a>
															</li>
														{/each}
													{/each}
												</ul>
											</Accordion.Content>
										</Accordion.Item>
									</Accordion.Root>
								{:else}
									<a
										href={item.href}
										class="flex items-center justify-between py-3"
										onclick={() => (open = false)}
									>
										<span class="font-serif text-base font-bold text-[#333]">
											{item.label}
										</span>
										<ChevronDown class="h-4 w-4 -rotate-90 text-gray-400" />
									</a>
								{/if}
							</li>
						{/each}
					</ul>
				</nav>

				<div class="flex shrink-0 flex-col gap-2 bg-white px-4 pt-2 pb-4 shadow-[0px_-2px_0.5px_rgba(249,244,255,0.75)]">
					<div class="flex items-center gap-2 rounded bg-[#faf6ef] px-2 py-3 text-xs leading-relaxed text-[#333]">
						<div class="flex min-w-0 flex-1 items-center gap-1">
							<Store class="h-5 w-5 shrink-0" strokeWidth={1.7} />
							<p class="min-w-0 flex-1">{t('mobileMenu.discover')}</p>
						</div>
						<a
							href="/stores"
							class="shrink-0 rounded-full bg-primary-deep px-4 py-2 font-bold text-white"
							onclick={() => (open = false)}
						>
							{t('header.browseStores')}
						</a>
					</div>
					<div class="flex items-start justify-between gap-4 text-xs leading-relaxed text-[#636363]">
						<p>
							{#if session.signedIn}
								<a href="/account" class="underline">{session.displayName || t('header.account')}</a>
							{:else}
								<a href="/login" class="underline">{t('header.signIn')}</a>
								{t('mobileMenu.or')}
								<a href="/register" class="underline">{t('mobileMenu.createAccount')}</a>
							{/if}
						</p>
						<a href="#" class="underline">{t('mobileMenu.support')}</a>
					</div>
				</div>
			</div>
		</Dialog.Content>
	</Dialog.Portal>
</Dialog.Root>
