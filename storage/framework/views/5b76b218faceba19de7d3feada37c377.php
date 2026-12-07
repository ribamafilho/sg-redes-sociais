<?php $__env->startSection('title', 'Insights'); ?>
<?php
    $fmt = fn ($v) => $v === null ? '–' : number_format((float) $v, 0, ',', '.');
    $cards = [
        'reach' => 'Contas alcançadas',
        'views' => 'Visualizações',
        'accounts_engaged' => 'Contas com engajamento',
        'total_interactions' => 'Interações',
        'likes' => 'Curtidas',
        'comments' => 'Comentários',
        'shares' => 'Compartilhamentos',
        'saves' => 'Salvamentos',
    ];
?>
<?php $__env->startSection('content'); ?>
<div class="page-head">
    <div>
        <h1><?php echo e('@'.$account->username); ?></h1>
        <p class="muted">
            <?php echo e($fmt($account->followers_count)); ?> seguidores
            <?php if($followersGrowth !== null): ?>
                · <span class="<?php echo e($followersGrowth >= 0 ? 'up' : 'down'); ?>"><?php echo e($followersGrowth >= 0 ? '+' : ''); ?><?php echo e($fmt($followersGrowth)); ?> no período</span>
            <?php endif; ?>
            · última coleta <?php echo e($account->last_synced_at?->timezone(config('app.timezone'))->format('d/m H:i') ?? 'nunca'); ?>

        </p>
    </div>
    <div class="actions">
        <form method="GET" action="<?php echo e(route('dashboard')); ?>" class="inline">
            <?php if($accounts->count() > 1): ?>
                <select name="conta" aria-label="Conta" onchange="this.form.submit()">
                    <?php $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $a): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($a->id); ?>" <?php if($a->id === $account->id): echo 'selected'; endif; ?>><?php echo e('@'.$a->username); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            <?php else: ?>
                <input type="hidden" name="conta" value="<?php echo e($account->id); ?>">
            <?php endif; ?>
            <select name="dias" aria-label="Período" onchange="this.form.submit()">
                <?php $__currentLoopData = $periods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($p); ?>" <?php if($p === $days): echo 'selected'; endif; ?>>Últimos <?php echo e($p); ?> dias</option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <noscript><button class="btn secondary" type="submit">Aplicar</button></noscript>
        </form>
        <form method="POST" action="<?php echo e(route('insights.sync', $account)); ?>">
            <?php echo csrf_field(); ?>
            <button class="btn" type="submit">Atualizar agora</button>
        </form>
    </div>
</div>

<?php if($account->status !== 'active'): ?>
    <div class="alert error">A Meta recusou o acesso a esta conta. <a href="<?php echo e(route('accounts.index')); ?>">Reconecte a conta</a>.</div>
<?php endif; ?>

<section class="grid-cards" aria-label="Resumo do período">
    <?php $__currentLoopData = $cards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <div class="stat">
            <span class="stat-label"><?php echo e($label); ?></span>
            <span class="stat-value"><?php echo e($fmt($totals[$key] ?? null)); ?></span>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</section>
<p class="muted small">Alcance e contas com engajamento são somas diárias, então a mesma pessoa pode contar em mais de um dia. A Meta pode levar até 48 horas para consolidar os números.</p>

<section class="card">
    <h2>Publicações do período <span class="muted">(<?php echo e($posts->count()); ?>)</span></h2>
    <?php if($posts->isEmpty()): ?>
        <p class="muted">Nenhuma publicação coletada neste período. Clique em “Atualizar agora”.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr>
                <th>Publicação</th><th>Tipo</th><th>Data</th>
                <th class="num">Alcance</th><th class="num">Views</th><th class="num">Curtidas</th>
                <th class="num">Coment.</th><th class="num">Compart.</th><th class="num">Salvos</th><th class="num">Interações</th>
            </tr></thead>
            <tbody>
            <?php $__currentLoopData = $posts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $post): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td class="caption">
                        <a href="<?php echo e($post->permalink); ?>" target="_blank" rel="noopener"><?php echo e(\Illuminate\Support\Str::limit($post->caption ?: '(sem legenda)', 70)); ?></a>
                    </td>
                    <td><?php echo e($post->typeLabel()); ?></td>
                    <td><?php echo e($post->posted_at?->timezone(config('app.timezone'))->format('d/m H:i')); ?></td>
                    <td class="num"><?php echo e($fmt($post->metric('reach'))); ?></td>
                    <td class="num"><?php echo e($fmt($post->metric('views'))); ?></td>
                    <td class="num"><?php echo e($fmt($post->like_count)); ?></td>
                    <td class="num"><?php echo e($fmt($post->comments_count)); ?></td>
                    <td class="num"><?php echo e($fmt($post->metric('shares'))); ?></td>
                    <td class="num"><?php echo e($fmt($post->metric('saved'))); ?></td>
                    <td class="num"><strong><?php echo e($fmt($post->metric('total_interactions'))); ?></strong></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Stories dos últimos 7 dias <span class="muted">(<?php echo e($stories->count()); ?>)</span></h2>
    <p class="muted small">A Meta só entrega métricas de stories nas primeiras 24 horas. O sistema coleta de hora em hora para não perder esses dados.</p>
    <?php if($stories->isNotEmpty()): ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Story</th><th>Data</th><th class="num">Alcance</th><th class="num">Views</th><th class="num">Respostas</th><th class="num">Compart.</th><th class="num">Visitas ao perfil</th></tr></thead>
            <tbody>
            <?php $__currentLoopData = $stories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $story): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td><a href="<?php echo e($story->permalink); ?>" target="_blank" rel="noopener"><?php echo e($story->media_type === 'VIDEO' ? 'Vídeo' : 'Imagem'); ?></a></td>
                    <td><?php echo e($story->posted_at?->timezone(config('app.timezone'))->format('d/m H:i')); ?></td>
                    <td class="num"><?php echo e($fmt($story->metric('reach'))); ?></td>
                    <td class="num"><?php echo e($fmt($story->metric('views'))); ?></td>
                    <td class="num"><?php echo e($fmt($story->metric('replies'))); ?></td>
                    <td class="num"><?php echo e($fmt($story->metric('shares'))); ?></td>
                    <td class="num"><?php echo e($fmt($story->metric('profile_visits'))); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Dia a dia</h2>
    <?php if($daily->isEmpty()): ?>
        <p class="muted">Sem métricas diárias ainda.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Dia</th><th class="num">Seguidores</th><th class="num">Alcance</th><th class="num">Views</th><th class="num">Interações</th><th class="num">Curtidas</th><th class="num">Coment.</th><th class="num">Compart.</th><th class="num">Salvos</th></tr></thead>
            <tbody>
            <?php $__currentLoopData = $daily; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $date => $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td><?php echo e(\Illuminate\Support\Carbon::parse($date)->format('d/m/Y')); ?></td>
                    <td class="num"><?php echo e($fmt($row['followers'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['reach'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['views'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['total_interactions'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['likes'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['comments'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['shares'] ?? null)); ?></td>
                    <td class="num"><?php echo e($fmt($row['saves'] ?? null)); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/sg-redes-sociais/app/Modules/Insights/resources/views/dashboard.blade.php ENDPATH**/ ?>