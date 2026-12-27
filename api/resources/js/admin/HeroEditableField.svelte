<script lang="ts">
	import { t } from './i18n';

	let {
		value,
		placeholder = '',
		editing = false,
		class: className = '',
		fieldLabel = '',
		maxlength,
		direction = 'rtl',
		onEdit,
		onInput,
		onDone
	}: {
		value: string;
		placeholder?: string;
		editing?: boolean;
		class?: string;
		fieldLabel?: string;
		maxlength?: number;
		direction?: 'auto' | 'rtl' | 'ltr';
		onEdit: () => void;
		onInput: (value: string) => void;
		onDone: () => void;
	} = $props();

	function focus(node: HTMLInputElement): void {
		node.focus();
		node.select();
	}

	function handleKeydown(event: KeyboardEvent): void {
		if (event.key === 'Enter') {
			event.preventDefault();
			event.stopPropagation();
			onDone();
		} else if (event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			onDone();
		}
	}
</script>

{#if editing}
	<input
		class="hero-inline-input {className}"
		type="text"
		{value}
		{placeholder}
		aria-label={fieldLabel || placeholder}
		dir={direction}
		{maxlength}
		use:focus
		oninput={(event) => onInput(event.currentTarget.value)}
		onkeydown={handleKeydown}
		onblur={onDone}
		onpointerdown={(event) => event.stopPropagation()}
	/>
{:else}
	<button
		type="button"
		class="hero-edit-field {className}"
		title={t('hero.editText', { field: fieldLabel || placeholder })}
		onclick={onEdit}
	>
		{#if value}
			{value}
		{:else}
			<span class="hero-edit-placeholder">{placeholder}</span>
		{/if}
	</button>
{/if}
