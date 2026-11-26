<script lang="ts">
	import { createDraggable } from '@dnd-kit/svelte';
	import type { Row } from './menu-types';

	let { row, label }: { row: Row; label: string } = $props();

	const { attach, attachHandle, isDragging, draggable } = createDraggable({
		id: row.id,
		data: { row }
	});

	// Keep the ghost label and the source row in sync with inline edits.
	$effect(() => {
		draggable.data = { row };
	});
</script>

<button
	type="button"
	class="drag-handle"
	class:is-dragging={isDragging}
	{@attach attach}
	{@attach attachHandle}
	onpointerdown={(event) => event.stopPropagation()}
	title={label}
	aria-label={label}
>
	<svg viewBox="0 0 10 16" fill="currentColor" aria-hidden="true">
		<circle cx="3" cy="3" r="1.2" />
		<circle cx="7" cy="3" r="1.2" />
		<circle cx="3" cy="8" r="1.2" />
		<circle cx="7" cy="8" r="1.2" />
		<circle cx="3" cy="13" r="1.2" />
		<circle cx="7" cy="13" r="1.2" />
	</svg>
</button>
