<?php $__env->startSection('title', __('admin.menu.title')); ?>
<?php $__env->startSection('eyebrow', __('admin.menu.eyebrow')); ?>
<?php $__env->startSection('heading', __('admin.menu.title')); ?>
<?php $__env->startSection('subheading', __('admin.menu.subheading')); ?>

<?php ($assetsReady = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))); ?>

<?php if($assetsReady): ?>
	<?php $__env->startPush('head'); ?>
		<?php echo app('Illuminate\Foundation\Vite')('resources/js/admin/main.ts'); ?>
	<?php $__env->stopPush(); ?>
<?php endif; ?>

<?php $__env->startSection('content'); ?>
	<?php if($assetsReady): ?>
		<div id="menu-manager" data-data-url="<?php echo e(route('admin.menu.data')); ?>" data-save-url="<?php echo e(route('admin.menu.save')); ?>">
			<div class="manager-loading"><?php echo e(__('admin.menu.loading')); ?></div>
		</div>
		<noscript>
			<div class="alert alert-error"><?php echo e(__('admin.menu.needs_js')); ?></div>
		</noscript>
	<?php else: ?>
		<div class="alert alert-error">
			<?php echo e(__('admin.menu.assets_missing')); ?>

		</div>
	<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>