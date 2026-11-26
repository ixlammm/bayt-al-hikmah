<script lang="ts">
	import { Vizel } from '@vizel/svelte';

	let {
		initial,
		placeholder,
		onchange
	}: { initial: string; placeholder: string; onchange: (markdown: string) => void } = $props();

	function handleUpdate({ editor }: { editor: { getMarkdown: () => string } }): void {
		onchange(editor.getMarkdown());
	}
</script>

<div class="message-editor">
	<Vizel initialMarkdown={initial} {placeholder} showToolbar onUpdate={handleUpdate} />
</div>
