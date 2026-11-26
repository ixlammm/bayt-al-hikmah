<script lang="ts">
	import { createDroppable } from '@dnd-kit/svelte';
	import type { Row } from './menu-types';

	let { row }: { row: Row } = $props();

	const { attach } = createDroppable({ id: row.id, data: { row } });

	// The droppable is the whole grid row, not this little anchor inside it.
	function attachToRow(node: HTMLElement): (() => void) | undefined {
		const rowElement = node.closest<HTMLElement>('.sv-grid-row');

		if (!rowElement) return;

		return attach(rowElement);
	}
</script>

<span class="drop-anchor" {@attach attachToRow}></span>
