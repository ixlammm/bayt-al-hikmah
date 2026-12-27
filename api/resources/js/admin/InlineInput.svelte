<script lang="ts">
	import { untrack } from 'svelte';

	let {
		value = '',
		placeholder = '',
		ariaLabel = '',
		direction = 'auto',
		allowEmpty = false,
		maxlength,
		onCommit,
		onCancel
	}: {
		value?: string;
		placeholder?: string;
		ariaLabel?: string;
		direction?: 'auto' | 'rtl' | 'ltr';
		allowEmpty?: boolean;
		maxlength?: number;
		onCommit: (value: string) => void;
		onCancel: () => void;
	} = $props();

	let current = $state(untrack(() => value));
	let finished = $state(false);

	function focus(node: HTMLInputElement): void {
		node.focus();
		node.select();
	}

	function commit(): void {
		if (finished) return;

		const next = current.trim();

		if (next === '' && !allowEmpty) {
			cancel();

			return;
		}

		finished = true;
		onCommit(next);
	}

	function cancel(): void {
		if (finished) return;

		finished = true;
		onCancel();
	}

	function handleKeydown(event: KeyboardEvent): void {
		if (event.key === 'Enter') {
			event.preventDefault();
			event.stopPropagation();
			commit();
		} else if (event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			cancel();
		}
	}
</script>

<input
	class="sf-inline-input"
	type="text"
	bind:value={current}
	{placeholder}
	aria-label={ariaLabel || placeholder}
	dir={direction}
	{maxlength}
	use:focus
	onkeydown={handleKeydown}
	onblur={commit}
	onpointerdown={(event) => event.stopPropagation()}
/>
