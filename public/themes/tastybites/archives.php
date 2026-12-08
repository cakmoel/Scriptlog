<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$archives = function_exists('archive_index') ? archive_index() : [];

$monthNames = [
    '01' => 'January', '02' => 'February', '03' => 'March',
    '04' => 'April', '05' => 'May', '06' => 'June',
    '07' => 'July', '08' => 'August', '09' => 'September',
    '10' => 'October', '11' => 'November', '12' => 'December'
];

$archivesByYear = [];
if (!empty($archives)) {
    foreach ($archives as $archive) {
        $year = $archive['year_archive'];
        if (!isset($archivesByYear[$year])) {
            $archivesByYear[$year] = [];
        }
        $archivesByYear[$year][] = $archive;
    }
}

?>

<div class="container mt-4">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <div class="archive-header">
                <h1><?= theme_escape_html(t('nav.archives')); ?></h1>
                <p class="archive-description"><?= theme_escape_html(sprintf(t('archive.browse_all'), array_sum(array_map(function ($y) {
                    return count($y);
                }, $archivesByYear)))); ?></p>
            </div>

            <div class="row">

                <?php if (!empty($archivesByYear)) : ?>
                    <?php foreach ($archivesByYear as $year => $yearArchives) : ?>
                        <div class="col-12 mb-4">
                            <h2 class="year-archive"><?= theme_escape_html($year); ?></h2>
                            <div class="archive-list">
                                <?php foreach ($yearArchives as $archive) :
                                    $month = str_pad($archive['month_archive'], 2, '0', STR_PAD_LEFT);
                                    $monthName = $monthNames[$month] ?? $month;
                                    $total = (int)$archive['total_archive'];

                                    $archive_url = theme_archive_url($month, (string)$year);
                                    ?>
                                    <div class="archive-item d-flex justify-content-between align-items-center">
                                        <a href="<?= $archive_url; ?>" class="archive-link">
                                            <span class="archive-month"><?= theme_escape_html($monthName); ?></span>
                                        </a>
                                        <span class="archive-count"><?= $total; ?> <?= theme_escape_html($total === 1 ? t('archive.post') : t('archive.posts')); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <div class="col-12">
                        <div class="widget text-center py-5">
                            <i class="fa fa-calendar-o fa-3x text-muted mb-3" aria-hidden="true"></i>
                            <p class="text-muted"><?= theme_escape_html(t('archive.empty')); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

            </div>

        </div>

        <?php
          include dirname(__FILE__) . '/sidebar.php';
        ?>

    </div>
</div>
