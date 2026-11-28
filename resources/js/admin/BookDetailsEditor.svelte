<script lang="ts">
	import { onMount } from 'svelte';
	import { Vizel } from '@vizel/svelte';

	let {
		initial = '',
		placeholder = '',
		inputId = 'book-details-input'
	}: { initial?: string; placeholder?: string; inputId?: string } = $props();

	let markdown = $state(initial);
	let input: HTMLInputElement | null = null;

	onMount(() => {
		input = document.getElementById(inputId) as HTMLInputElement | null;

		if (input) input.value = markdown;
	});

	$effect(() => {
		if (input) input.value = markdown;
	});

	function handleUpdate({ editor }: { editor: { getMarkdown: () => string } }): void {
		markdown = editor.getMarkdown();
	}
</script>

<div class="message-editor book-details-editor">
	<Vizel initialMarkdown={initial} {placeholder} showToolbar onUpdate={handleUpdate} />
</div>
