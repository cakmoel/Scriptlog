<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

$searchResults = isset($GLOBALS['search_results']) && is_array($GLOBALS['search_results'])
    ? $GLOBALS['search_results']
    : array();
$searchKeywordRaw = isset($GLOBALS['search_keyword'])
    ? (string)$GLOBALS['search_keyword']
    : '';
$searchKeyword = theme_escape_html($searchKeywordRaw);
$searchPagination = isset($GLOBALS['search_pagination']) && is_array($GLOBALS['search_pagination'])
    ? $GLOBALS['search_pagination']
    : array();
$searchRateLimited = isset($GLOBALS['search_rate_limited']) && (bool)$GLOBALS['search_rate_limited'];
$hasError = array_key_exists('error', $searchResults);

$results = isset($searchResults['results']) && is_array($searchResults['results'])
    ? $searchResults['results']
    : array();
$totalRows = isset($searchResults['totalRows']) ? (int)$searchResults['totalRows'] : 0;
$currentPage = isset($searchPagination['page']) ? (int)$searchPagination['page'] : 1;
$totalPages = isset($searchPagination['totalPages']) ? (int)$searchPagination['totalPages'] : 0;
$paginationHtml = isset($searchPagination['html']) ? (string)$searchPagination['html'] : '';
$searchAction = function_exists('theme_search_url') ? theme_search_url() : (string)app_url() . DS;
?>

<div class="container mt-5">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <!-- A real GET form keeps search usable without JavaScript. -->
            <section class="page-search mb-4" aria-labelledby="page-search-heading">
                <h2 id="page-search-heading" class="sr-only"><?= theme_escape_html(t('search.title', array('keyword' => $searchKeywordRaw))); ?></h2>
                <form action="<?= theme_escape_html($searchAction); ?>" method="get" role="search" class="form-inline search-page-form">
                    <label for="search-page-input" class="sr-only"><?= theme_escape_html(t('search.form.label')); ?></label>
                    <input type="search" id="search-page-input" name="q" class="form-control form-control-lg mr-2"
                           value="<?= $searchKeyword; ?>"
                           placeholder="<?= theme_escape_html(t('search.form.placeholder')); ?>"
                           autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="100"
                           aria-describedby="page-search-hint">
                    <button type="submit" class="btn btn-primary btn-lg"><?= theme_escape_html(t('search.form.submit')); ?></button>
                    <p id="page-search-hint" class="sr-only"><?= theme_escape_html(t('search.form.hint')); ?></p>
                </form>
            </section>

            <section aria-labelledby="search-heading">
                <header class="archive-header mb-5">
                    <h1 id="search-heading"><?= theme_escape_html(t('search.title', array('keyword' => $searchKeywordRaw))); ?></h1>
                    <?php if ($searchKeyword !== '') : ?>
                        <p class="text-muted" aria-live="polite">
                            <?php if ($totalRows > 0) : ?>
                                <?= theme_escape_html(t('search.found_results', array('count' => $totalRows, 'keyword' => $searchKeywordRaw))); ?>
                            <?php else : ?>
                                <?= theme_escape_html(t('search.no_results', array('keyword' => $searchKeywordRaw))); ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </header>

                <?php if ($searchRateLimited) : ?>
                    <div class="alert alert-warning" role="alert">
                        <?= theme_escape_html(t('search.rate_limited')); ?>
                    </div>

                <?php elseif ($hasError) : ?>
                    <div class="alert alert-warning" role="alert">
                        <?= theme_escape_html(t('search.error')); ?>
                    </div>

                <?php elseif ($searchKeyword !== '' && !empty($results)) : ?>
                    <?php if ($totalPages > 1) : ?>
                        <p class="text-muted text-center small" role="status">
                            <?= theme_escape_html(t('search.page_x_of_y', array('page' => $currentPage, 'total' => $totalPages))); ?>
                        </p>
                    <?php endif; ?>

                    <div class="search-results-list" role="list" aria-label="<?= theme_escape_html(t('search.title', array('keyword' => $searchKeywordRaw))); ?>">
                        <?php foreach ($results as $item) :
                            $itemId = isset($item->ID) ? (int)$item->ID : 0;
                            $itemTitleRaw = isset($item->post_title) ? (string)$item->post_title : '';
                            $itemTitle = theme_escape_title($itemTitleRaw);
                            $itemType = isset($item->post_type) ? (string)$item->post_type : 'blog';
                            $itemDate = isset($item->post_date) ? theme_escape_html(make_date($item->post_date)) : '';
                            $itemDateTime = isset($item->post_date) ? theme_escape_html((string)$item->post_date) : '';
                            $itemExcerpt = isset($item->post_content)
                                ? paragraph_l2br(safe_html(paragraph_trim($item->post_content)))
                                : '';
                            $itemSlug = isset($item->post_slug) ? (string)$item->post_slug : '';

                            if ($itemType === 'page') {
                                $itemUrl = theme_page_url(array('ID' => $itemId, 'post_slug' => $itemSlug));
                                $typeLabel = theme_escape_html(t('search.type.page'));
                            } else {
                                $itemUrl = theme_post_url(array('ID' => $itemId, 'post_slug' => $itemSlug));
                                $typeLabel = theme_escape_html(t('search.type.post'));
                            }
                            ?>
                        <article class="search-result-item media mb-4 pb-4 border-bottom" role="listitem">
                            <div class="media-body">
                                <h3 class="h5 mt-0"><a href="<?= $itemUrl; ?>"><?= $itemTitle; ?></a></h3>
                                <div class="text-muted small mb-2">
                                    <span class="badge badge-secondary"><?= $typeLabel; ?></span>
                                    <?php if ($itemDateTime !== '') : ?>
                                        <time datetime="<?= $itemDateTime; ?>" class="ml-2"><?= $itemDate; ?></time>
                                    <?php endif; ?>
                                </div>
                                <p><?= $itemExcerpt; ?></p>
                                <a href="<?= $itemUrl; ?>" class="btn btn-sm btn-outline-primary"
                                   aria-label="<?= theme_escape_html(sprintf(t('search.read_more_aria'), theme_text($itemTitleRaw))); ?>">
                                    <?= theme_escape_html(t('search.read_more')); ?>
                                </a>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($paginationHtml !== '') : ?>
                        <?= $paginationHtml; ?>
                        <p class="text-muted text-center small" role="status">
                            <?= theme_escape_html(t('search.page_x_of_y', array('page' => $currentPage, 'total' => $totalPages))); ?>
                        </p>
                    <?php endif; ?>

                <?php elseif ($searchKeyword !== '') : ?>
                    <div class="alert alert-info text-center py-5 empty-state" role="status">
                        <h2 class="h4 text-muted"><?= theme_escape_html(t('search.no_results_title')); ?></h2>
                        <p class="text-muted"><?= theme_escape_html(t('search.try_different_keywords')); ?></p>
                    </div>

                <?php else : ?>
                    <div class="text-center py-5 empty-state" role="status">
                        <h2 class="h4 text-muted"><?= theme_escape_html(t('search.enter_keyword_title')); ?></h2>
                        <p class="text-muted"><?= theme_escape_html(t('search.enter_keyword')); ?></p>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php include __DIR__ . '/sidebar.php'; ?>
    </div>
</div>
