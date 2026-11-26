<script lang="ts">
	import { onMount } from 'svelte';
	import { ApiError, apiGet, apiPut } from './api';
	import { t } from './i18n';
	import { inlinePreview, plainPreview } from './preview';
	import MessageEditor from './MessageEditor.svelte';

	let { dataUrl, saveUrl }: { dataUrl: string; saveUrl: string } = $props();

	type Message = { uid: string; markdown: string; is_active: boolean };
	type PayloadMessage = { markdown: string; is_active: boolean };
	type DataResponse = { messages: PayloadMessage[]; saved_at?: string };

	let sequence = 0;
	const uid = () => `message-${++sequence}`;

	let messages = $state<Message[]>([]);
	let selectedUid = $state<string | null>(null);
	let loading = $state(true);
	let saving = $state(false);
	let dirty = $state(false);
	let savedAt = $state<string | null>(null);
	let error = $state<string | null>(null);

	const selected = $derived(messages.find((message) => message.uid === selectedUid) ?? null);
	const activeCount = $derived(messages.filter((message) => message.is_active).length);
	const previewHtml = $derived(selected ? inlinePreview(selected.markdown) : '');

	onMount(load);

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			messages = fromPayload(data.messages);
			selectedUid = messages[0]?.uid ?? null;
			dirty = false;
			savedAt = null;
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('topbar.loadFailed');
		} finally {
			loading = false;
		}
	}

	function fromPayload(payload: PayloadMessage[]): Message[] {
		return payload.map((message) => ({
			uid: uid(),
			markdown: message.markdown,
			is_active: message.is_active
		}));
	}

	function markDirty(): void {
		dirty = true;
		savedAt = null;
	}

	function addMessage(): void {
		const message: Message = { uid: uid(), markdown: '', is_active: true };

		messages.push(message);
		selectedUid = message.uid;
		markDirty();
	}

	function selectMessage(message: Message): void {
		selectedUid = message.uid;
	}

	function removeMessage(message: Message): void {
		if (!window.confirm(t('topbar.delete'))) {
			return;
		}

		messages = messages.filter((candidate) => candidate.uid !== message.uid);

		if (selectedUid === message.uid) {
			selectedUid = messages[0]?.uid ?? null;
		}

		markDirty();
	}

	function moveMessage(message: Message, direction: -1 | 1): void {
		const index = messages.findIndex((candidate) => candidate.uid === message.uid);
		const target = index + direction;

		if (index < 0 || target < 0 || target >= messages.length) {
			return;
		}

		const [moved] = messages.splice(index, 1);
		messages.splice(target, 0, moved);
		markDirty();
	}

	function toggleActive(message: Message): void {
		message.is_active = !message.is_active;
		markDirty();
	}

	function updateMarkdown(markdown: string): void {
		if (selected && selected.markdown !== markdown) {
			selected.markdown = markdown;
			markDirty();
		}
	}

	async function save(): Promise<void> {
		if (saving) return;

		const empty = messages.find((message) => message.markdown.trim() === '');

		if (empty) {
			selectedUid = empty.uid;
			error = t('topbar.emptyMessage');
			return;
		}

		saving = true;
		error = null;

		try {
			const data = await apiPut<DataResponse>(saveUrl, {
				messages: messages.map((message) => ({
					markdown: message.markdown,
					is_active: message.is_active
				}))
			});

			messages = fromPayload(data.messages);
			selectedUid = messages[0]?.uid ?? null;
			dirty = false;
			savedAt = data.saved_at ?? new Date().toISOString();
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('topbar.saveFailed');
		} finally {
			saving = false;
		}
	}

	function discard(): void {
		if (dirty && !window.confirm(t('common.discard') + '?')) {
			return;
		}

		load();
	}

	$effect(() => {
		if (!dirty) return;

		const handler = (event: BeforeUnloadEvent) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener('beforeunload', handler);

		return () => window.removeEventListener('beforeunload', handler);
	});
</script>

{#if loading}
	<div class="manager-loading">{t('topbar.loading')}</div>
{:else}
	{#if error}
		<div class="alert alert-error manager-error" role="alert">{error}</div>
	{/if}

	<div class="topbar-layout">
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{t('topbar.list_title_short')}</h2>
					<p class="panel-desc">{t('topbar.listHelp')}</p>
				</div>
				<div class="panel-actions">
					<button type="button" class="btn btn-secondary btn-sm" onclick={addMessage}>+ {t('topbar.add')}</button>
				</div>
			</div>

			<div class="panel-body flush">
				<ul class="message-list">
					{#each messages as message, index (message.uid)}
						<li>
							<div
								class="message-row"
								class:is-selected={message.uid === selectedUid}
								role="button"
								tabindex="0"
								onclick={() => selectMessage(message)}
								onkeydown={(event) => {
									if (event.key === 'Enter' || event.key === ' ') {
										event.preventDefault();
										selectMessage(message);
									}
								}}
							>
								<div class="message-row-main">
									<div class="message-row-text" dir="auto">
										{plainPreview(message.markdown) || t('topbar.untitled')}
									</div>
									<div class="message-row-meta">
										<span class="badge" class:badge-success={message.is_active} class:badge-muted={!message.is_active}>
											{message.is_active ? t('topbar.active') : t('topbar.inactive')}
										</span>
										<span>#{index + 1}</span>
									</div>
								</div>
								<div class="message-row-tools" onclick={(event) => event.stopPropagation()}>
									<button type="button" title={t('common.moveUp')} onclick={() => moveMessage(message, -1)}>↑</button>
									<button type="button" title={t('common.moveDown')} onclick={() => moveMessage(message, 1)}>↓</button>
									<button
										type="button"
										class="danger"
										title={t('common.delete')}
										onclick={() => removeMessage(message)}
									>
										✕
									</button>
								</div>
							</div>
						</li>
					{:else}
						<li class="empty-state">{t('topbar.empty')}</li>
					{/each}
				</ul>
			</div>

			<div class="panel-foot">
				<span>{t('topbar.active_count', { active: activeCount, total: messages.length })}</span>
			</div>
		</section>

		<div class="message-main">
			{#if selected}
				<section class="panel">
					<div class="panel-head has-border">
						<div>
							<h2 class="panel-title">{t('topbar.editor_title')}</h2>
							<p class="panel-desc">{t('topbar.editor_desc')}</p>
						</div>
						<div class="panel-actions">
							{#if dirty}
								<span class="badge badge-warning">{t('common.unsaved')}</span>
							{:else if savedAt}
								<span class="badge badge-success">{t('common.saved')}</span>
							{/if}
							<button type="button" class="btn btn-primary btn-sm" onclick={save} disabled={saving || !dirty}>
								{saving ? t('common.saving') : t('common.save')}
							</button>
							<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
								{t('common.discard')}
							</button>
						</div>
					</div>

					<div class="panel-body pt">
						<div class="message-options">
							<label class="checkbox">
								<input
									type="checkbox"
									checked={selected.is_active}
									onchange={() => toggleActive(selected)}
								/>
								{t('topbar.showOnSite')}
							</label>
							<span class="muted">{t('topbar.formatHint')}</span>
						</div>

						{#key selected.uid}
							<MessageEditor
								initial={selected.markdown}
								placeholder={t('topbar.placeholder')}
								onchange={updateMarkdown}
							/>
						{/key}
					</div>

					<div class="panel-foot">
						<span>{t('topbar.foot_note')}</span>
					</div>
				</section>

				<section class="panel">
					<div class="panel-head has-border">
						<div>
							<h2 class="panel-title">{t('topbar.preview')}</h2>
						</div>
					</div>
					<div class="panel-body flush">
						<div class="site-preview" style="border: 0">
							<div class="site-preview-bar" dir="rtl">
								{#if previewHtml}
									{@html previewHtml}
								{:else}
									<span class="muted">{t('topbar.previewEmpty')}</span>
								{/if}
							</div>
						</div>
					</div>
				</section>
			{:else}
				<div class="panel empty-state">{t('topbar.select')}</div>
			{/if}
		</div>
	</div>
{/if}
