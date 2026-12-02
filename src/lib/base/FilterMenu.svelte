<script lang="ts">
	import { Popover } from 'bits-ui';
	import Check from '@lucide/svelte/icons/check';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import ChevronUp from '@lucide/svelte/icons/chevron-up';
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import type { FilterOption } from './types';

	let {
		label,
		options,
		selected = $bindable<string[]>([]),
		multiple = true,
		onchange,
		applyLabel = t('base.apply'),
		clearLabel = t('base.clear'),
		class: className
	}: {
		label: string;
		options: FilterOption[];
		selected?: string[];
		multiple?: boolean;
		onchange?: (selected: string[]) => void;
		applyLabel?: string;
		clearLabel?: string;
		class?: string;
	} = $props();

	let open = $state(false);

	function toggle(value: string) {
		const next = multiple
			? selected.includes(value)
				? selected.filter((item) => item !== value)
				: [...selected, value]
			: selected.includes(value)
				? []
				: [value];
		selected = next;
		onchange?.(next);
	}

	function clear() {
		selected = [];
		onchange?.([]);
	}
</script>

<Popover.Root bind:open>
	<Popover.Trigger
		class={cn(
			'flex h-10 cursor-pointer items-center justify-center gap-1 rounded-full border-2 border-line bg-surface ps-4 pe-2 text-sm font-bold whitespace-nowrap text-ink transition-colors',
			'data-[state=open]:border-primary data-[state=open]:bg-white',
			className
		)}
	>
		{label}
		{#if selected.length}
			<span class="ms-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary-deep px-1 text-[11px] text-white">
				{selected.length}
			</span>
		{/if}
		{#if open}
			<ChevronUp class="ms-2 h-4 w-4" aria-hidden="true" />
		{:else}
			<ChevronDown class="ms-2 h-4 w-4" aria-hidden="true" />
		{/if}
	</Popover.Trigger>

	<Popover.Portal>
		<Popover.Content
			side="bottom"
			align="start"
			sideOffset={6}
			class="z-50 w-64 rounded-lg border border-line bg-white p-2 shadow-card outline-none"
		>
			<ul class="flex max-h-72 flex-col overflow-y-auto">
				{#each options as option}
					<li>
						<button
							type="button"
							aria-pressed={selected.includes(option.value)}
							onclick={() => toggle(option.value)}
							class="flex w-full cursor-pointer items-center gap-2.5 rounded-md px-2 py-2 text-start text-sm text-ink hover:bg-surface"
						>
							<span
								class={cn(
									'flex h-4 w-4 shrink-0 items-center justify-center rounded border',
									selected.includes(option.value)
										? 'border-primary-deep bg-primary-deep text-white'
										: 'border-line-strong bg-white'
								)}
							>
								{#if selected.includes(option.value)}
									<Check class="h-3 w-3" strokeWidth={3} aria-hidden="true" />
								{/if}
							</span>
							<span class="flex-1">{option.label}</span>
							{#if option.count !== undefined}
								<span class="text-xs text-muted">{option.count}</span>
							{/if}
						</button>
					</li>
				{/each}
			</ul>

			<div class="mt-1 flex items-center justify-between border-t border-line px-1 pt-2">
				<button type="button" class="cursor-pointer text-xs font-bold text-muted hover:text-ink" onclick={clear}>
					{clearLabel}
				</button>
				<button
					type="button"
					class="cursor-pointer rounded-full bg-primary-deep px-3 py-1.5 text-xs font-bold text-white hover:bg-[#463627]"
					onclick={() => (open = false)}
				>
					{applyLabel}
				</button>
			</div>
		</Popover.Content>
	</Popover.Portal>
</Popover.Root>
