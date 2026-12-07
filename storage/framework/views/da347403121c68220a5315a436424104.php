<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $__env->yieldContent('title', 'Painel'); ?> · SG Redes Sociais</title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
</head>
<body>
<?php if(auth()->guard()->check()): ?>
<header class="topbar">
    <a class="brand" href="<?php echo e(route('dashboard')); ?>">SG Redes Sociais</a>
    <nav>
        <a href="<?php echo e(route('dashboard')); ?>" class="<?php echo \Illuminate\Support\Arr::toCssClasses(['active' => request()->routeIs('dashboard')]); ?>">Insights</a>
        <a href="<?php echo e(route('accounts.index')); ?>" class="<?php echo \Illuminate\Support\Arr::toCssClasses(['active' => request()->routeIs('accounts.*')]); ?>">Contas</a>
    </nav>
    <form method="POST" action="<?php echo e(route('logout')); ?>">
        <?php echo csrf_field(); ?>
        <button class="link" type="submit">Sair</button>
    </form>
</header>
<?php endif; ?>
<main class="container">
    <?php if(session('status')): ?>
        <div class="alert success" role="status"><?php echo e(session('status')); ?></div>
    <?php endif; ?>
    <?php if(session('error')): ?>
        <div class="alert error" role="alert"><?php echo e(session('error')); ?></div>
    <?php endif; ?>
    <?php echo $__env->yieldContent('content'); ?>
</main>
</body>
</html>
<?php /**PATH /home/user/sg-redes-sociais/resources/views/layouts/app.blade.php ENDPATH**/ ?>