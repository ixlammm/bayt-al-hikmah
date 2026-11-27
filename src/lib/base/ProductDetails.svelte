<script lang="ts">
	import { cn } from './utils';
	import type { DetailRow } from './types';
	import { t } from '#lib/i18n';

	let {
		rows,
		title = t('base.productDetails'),
		class: className
	}: {
		rows: DetailRow[];
		title?: string;
		class?: string;
	} = $props();
</script>

<section class={cn('w-full', className)}>
	<h2 class="font-serif text-xl font-bold text-ink">{title}</h2>
	<table class="table-auto pt-4 text-sm">
		<tbody>
			{#each rows as row}
				<tr>
					<td class="py-1 pe-5 align-top text-muted">{row.label}</td>
					<td class="py-1 text-ink">{row.value}</td>
				</tr>
			{/each}
		</tbody>
	</table>
</section>
