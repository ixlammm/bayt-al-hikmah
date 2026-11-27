<?php ($editing = $category->exists); ?>

<?php $__env->startSection('title', $editing ? __('admin.categories.edit_title', ['name' => $category->name]) : __('admin.categories.create_title')); ?>
<?php $__env->startSection('heading', $editing ? __('admin.categories.edit_title', ['name' => $category->name]) : __('admin.categories.create_title')); ?>
<?php $__env->startSection('subheading', __('admin.categories.subheading')); ?>

<?php $__env->startSection('actions'); ?>
	<a class="btn btn-secondary btn-sm" href="<?php echo e(route('admin.categories.index')); ?>"><?php echo e(__('admin.common.back')); ?></a>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('content'); ?>
	<form method="POST" action="<?php echo e($editing ? route('admin.categories.update', $category) : route('admin.categories.store')); ?>" class="panel form-panel">
		<?php echo csrf_field(); ?>
		<?php if($editing): ?>
			<?php echo method_field('PUT'); ?>
		<?php endif; ?>

		<div class="panel-body">
			<div class="form-grid">
				<label class="field">
					<span class="field-label"><?php echo e(__('admin.categories.name')); ?></span>
					<input class="input" type="text" name="name" value="<?php echo e(old('name', $category->name)); ?>" placeholder="<?php echo e(__('admin.categories.name_placeholder')); ?>" dir="auto" maxlength="100" required autofocus>
				</label>

				<label class="field">
					<span class="field-label"><?php echo e(__('admin.categories.slug')); ?></span>
					<input class="input" type="text" name="slug" value="<?php echo e(old('slug', $category->slug)); ?>" dir="ltr" maxlength="140" required>
					<span class="field-hint"><?php echo e(__('admin.categories.slug_help')); ?></span>
				</label>

				<label class="field">
					<span class="field-label"><?php echo e(__('admin.categories.position')); ?></span>
					<input class="input" type="number" name="position" value="<?php echo e(old('position', $category->position)); ?>" min="0" max="9999">
					<span class="field-hint"><?php echo e(__('admin.categories.position_help')); ?></span>
				</label>
			</div>

			<label class="field" style="margin-top: 14px">
				<span class="field-label"><?php echo e(__('admin.categories.description')); ?></span>
				<textarea class="input textarea" name="description" rows="4" dir="auto" maxlength="2000"><?php echo e(old('description', $category->description)); ?></textarea>
				<span class="field-hint"><?php echo e(__('admin.categories.description_help')); ?></span>
			</label>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="<?php echo e(route('admin.categories.index')); ?>"><?php echo e(__('admin.common.cancel')); ?></a>
			<button type="submit" class="btn btn-primary btn-sm"><?php echo e(__('admin.common.save')); ?></button>
		</div>
	</form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>