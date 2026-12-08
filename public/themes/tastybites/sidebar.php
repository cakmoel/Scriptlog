<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

$sidebar = function_exists('prepare_sidebar') ? prepare_sidebar() : null;
$searchAction = ($sidebar !== null && $sidebar->searchAction() !== '')
    ? $sidebar->searchAction()
    : (function_exists('theme_search_url') ? theme_search_url() : (string)app_url() . DS);
?>
<aside class="col-lg-4">

    <!-- Widget [Search Bar Widget] -->
    <div class="widget search">
        <header>
            <h3 class="h6"><?= theme_escape_html(t('sidebar.search.title')); ?></h3>
        </header>
        <form action="<?= theme_escape_html($searchAction); ?>" method="get" class="search-form" id="ajax-search-form" role="search" aria-label="<?= theme_escape_html(t('sidebar.search.title')); ?>">
            <div class="form-group search-input-group">
                <label for="search-keyword" class="sr-only"><?= theme_escape_html(t('sidebar.search.placeholder')); ?></label>
                <input type="search" id="search-keyword" name="q" class="form-control search-input"
                       placeholder="<?= theme_escape_html(t('sidebar.search.placeholder')); ?>"
                       autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="100"
                       role="combobox" aria-autocomplete="list" aria-describedby="search-hint search-results"
                       aria-controls="search-results" aria-expanded="false">
                <button type="button" class="search-clear" id="search-clear" aria-label="<?= theme_escape_html(t('sidebar.search.clear')); ?>" hidden>
                    <i class="fa fa-times" aria-hidden="true"></i>
                </button>
                <button type="submit" class="submit search-submit" aria-label="<?= theme_escape_html(t('sidebar.search.submit')); ?>">
                    <i class="fa fa-search" aria-hidden="true"></i>
                </button>
            </div>
            <p class="sr-only" id="search-hint"><?= theme_escape_html(t('sidebar.search.hint')); ?></p>
            <div id="search-results" class="search-results" role="listbox" aria-label="<?= theme_escape_html(t('sidebar.search.title')); ?>" aria-live="polite" aria-atomic="true"></div>
            <div id="search-error" class="search-error" aria-live="assertive"></div>
            <div class="hp-field" style="display:none" aria-hidden="true">
                <input type="text" name="search_verify" id="search-verify" autocomplete="off" tabindex="-1" value="">
            </div>
        </form>
    </div>

    <!-- Widget [Latest Posts Widget] -->
    <div class="widget latest-posts">
        <?php
        $latestPosts = ($sidebar !== null) ? $sidebar->latestPosts() : array();
        if (!empty($latestPosts)) :
            ?>
            <header>
                <h3 class="h6"><?= theme_escape_html(t('sidebar.latest_posts.title')); ?></h3>
            </header>

            <div class="blog-posts">
                <?php foreach ($latestPosts as $latest_post) : ?>
                    <a href="<?= $latest_post->url(); ?>">
                        <div class="item d-flex align-items-center">
                            <div class="title">
                                <strong><?= $latest_post->title(); ?></strong>
                                <div class="d-flex align-items-center">
                                    <div class="views"><i class="fa fa-user-circle" aria-hidden="true"></i> <?= $latest_post->author(); ?></div>
                                    <div class="comments"><i class="fa fa-comment-o" aria-hidden="true"></i> <?= $latest_post->comments(); ?></div>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Categories -->
    <div class="widget categories">
        <header>
            <h3 class="h6"><?= theme_escape_html(t('sidebar.categories.title')); ?></h3>
        </header>

        <?php
        $categories = ($sidebar !== null) ? $sidebar->categories() : array();
        foreach ($categories as $category) :
            ?>
            <div class="item d-flex justify-content-between">
                <a href="<?= $category['url']; ?>"><?= $category['title']; ?></a>
                <span><?= $category['count']; ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Widget [Archives Widget] -->
    <div class="widget categories">
        <header>
            <h3 class="h6"><?= theme_escape_html(t('sidebar.archives.title')); ?></h3>
        </header>

        <?php
        $archives = ($sidebar !== null) ? $sidebar->archives() : array();
        foreach ($archives as $archive) :
            ?>
            <div class="item d-flex justify-content-between">
                <a href="<?= $archive['url']; ?>" title="<?= $archive['label']; ?>"><?= $archive['label']; ?></a>
                <span><?= $archive['count']; ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Widget [Tags Cloud Widget] -->
    <div class="widget tags">
        <header>
            <h3 class="h6"><?= theme_escape_html(t('sidebar.tags.title')); ?></h3>
        </header>
        <ul class="list-inline">
            <?php
            $tags = ($sidebar !== null) ? $sidebar->tags() : array();
            foreach ($tags as $tag) :
                ?>
                <li class="list-inline-item">
                    <a href="<?= $tag['url']; ?>" class="tag" title="<?= $tag['label']; ?>">#<?= $tag['label']; ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</aside>
