<?php $__env->startSection('title', 'Contas'); ?>
<?php $__env->startSection('content'); ?>
<div class="page-head">
    <h1>Contas do Instagram</h1>
    <?php if($configured): ?>
        <form method="POST" action="<?php echo e(route('accounts.connect')); ?>">
            <?php echo csrf_field(); ?>
            <button class="btn" type="submit"><?php echo e($accounts->isEmpty() ? 'Conectar conta' : 'Conectar ou reconectar'); ?></button>
        </form>
    <?php endif; ?>
</div>

<?php if (! ($configured)): ?>
    <div class="alert error">O app da Meta ainda não foi configurado. Preencha <code>META_APP_ID</code> e <code>META_APP_SECRET</code> no arquivo <code>.env</code>.</div>
<?php endif; ?>

<?php if($accounts->isEmpty()): ?>
    <section class="card empty">
        <p>Nenhuma conta conectada ainda.</p>
        <p class="muted">A conta precisa ser Profissional (Empresa ou Criador) e estar vinculada a uma Página do Facebook.</p>
    </section>
<?php else: ?>
    <section class="card">
        <table class="table">
            <thead><tr><th>Conta</th><th>Página</th><th class="num">Seguidores</th><th>Situação</th><th>Última coleta</th><th></th></tr></thead>
            <tbody>
            <?php $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td><strong><?php echo e('@'.$account->username); ?></strong><br><span class="muted"><?php echo e($account->name); ?></span></td>
                    <td><?php echo e($account->page_name); ?></td>
                    <td class="num"><?php echo e(number_format($account->followers_count ?? 0, 0, ',', '.')); ?></td>
                    <td>
                        <?php if($account->status === 'active'): ?>
                            <span class="badge ok">Ativa</span>
                        <?php else: ?>
                            <span class="badge warn" title="<?php echo e($account->last_error); ?>">Reconectar</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($account->last_synced_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Nunca'); ?></td>
                    <td>
                        <form method="POST" action="<?php echo e(route('accounts.destroy', $account)); ?>" onsubmit="return confirm('Desconectar esta conta? Os dados coletados serão apagados.')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button class="link danger" type="submit">Desconectar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/sg-redes-sociais/app/Modules/Accounts/resources/views/index.blade.php ENDPATH**/ ?>