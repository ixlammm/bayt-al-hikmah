<script lang="ts">
	import { NavigationMenu } from 'bits-ui';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import type { NavItem } from '#lib/types/site';
	import { t } from '#lib/i18n';

	let { items }: { items: NavItem[] } = $props();
</script>

<NavigationMenu.Root dir="rtl" class="relative z-20 hidden h-12 w-full items-center justify-center lg:flex" aria-label={t('navMenu.label')}>
	<NavigationMenu.List class="flex h-full w-full items-center justify-center gap-0.5 xl:gap-0">
		{#each items as item}
			<NavigationMenu.Item value={item.label} class="flex h-full items-center">
				{#if item.groups?.length}
					<NavigationMenu.Trigger
						class="group flex h-full cursor-pointer items-center border-b-2 border-transparent px-1 text-center text-sm whitespace-nowrap text-[#333] no-underline hover:border-primary hover:text-primary data-[state=open]:border-primary data-[state=open]:text-primary xl:px-2 2xl:px-4"
					>
						{item.label}
						<ChevronDown
							class="ms-1 h-3 w-3 transition-transform duration-300 group-data-[state=open]:rotate-180"
							strokeWidth={2}
						/>
					</NavigationMenu.Trigger>
					<NavigationMenu.Content
						class="absolute top-0 start-0 w-full data-[state=closed]:hidden"
					>
						<div class="px-8 py-8 text-sm text-[#2c293b]">
							<div class="mx-auto flex max-w-7xl gap-10">
								<div class="flex flex-1 flex-col gap-7">
									{#each item.groups as group}
										<div>
											{#if group.title}
												<p class="mb-3 text-xs font-bold text-gray-500">
													{group.title}
												</p>
											{/if}
											<ul class="grid grid-cols-2 gap-x-8 gap-y-2.5 md:grid-cols-4">
												{#each group.links as link}
													<li class="flex">
														<a
															href={link.href}
															class="text-[15px] leading-relaxed text-[#333] decoration-primary underline-offset-4 hover:text-gray-800 hover:underline"
														>
															{link.label}
														</a>
													</li>
												{/each}
											</ul>
										</div>
									{/each}
								</div>
								{#if item.promo}
									<a
										href={item.promo.href}
										class="flex w-64 shrink-0 flex-col justify-between rounded-lg bg-primary-tint p-5 transition-colors hover:bg-primary-soft"
									>
										<div>
											<p class="mb-2 font-serif text-xl leading-snug font-bold text-[#2c293b]">
												{item.promo.title}
											</p>
											<p class="text-sm leading-snug text-[#333]">{item.promo.text}</p>
										</div>
										<span class="mt-4 text-sm font-bold text-primary underline underline-offset-4">
											{item.promo.cta}
										</span>
									</a>
								{/if}
							</div>
						</div>
					</NavigationMenu.Content>
				{:else}
					<NavigationMenu.Link
						href={item.href}
						class="flex h-full items-center border-b-2 border-transparent px-1 text-sm whitespace-nowrap text-[#333] no-underline hover:border-primary hover:text-primary xl:px-2 2xl:px-4"
					>
						{item.label}
					</NavigationMenu.Link>
				{/if}
			</NavigationMenu.Item>
		{/each}
	</NavigationMenu.List>

	<div class="absolute top-full start-0 z-50 flex w-full justify-center">
		<NavigationMenu.Viewport
			class="relative h-[var(--bits-navigation-menu-viewport-height)] w-full overflow-hidden border-t border-gray-100 bg-white shadow-[0_12px_30px_rgba(44,41,59,0.14)] data-[state=closed]:hidden"
		/>
	</div>
</NavigationMenu.Root>
