<script lang="ts">
	import { createDroppable } from '@dnd-kit/svelte';
	import type { IndexRow } from './index-types';

	let { row }: { row: IndexRow } = $props();

	const { attach } = createDroppable({ id: row.id, data: { row } });

	function attachToRow(node: HTMLElement): (() => void) | undefined {
		const rowElement = node.closest<HTMLElement>('.sv-grid-row');

		if (!rowElement) return;

		return attach(rowElement);
	}
</script>

<span class="drop-anchor" {@attach attachToRow}></span>
