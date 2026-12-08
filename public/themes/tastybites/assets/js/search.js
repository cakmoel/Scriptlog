/**
 * TastyBites live search widget.
 *
 * Live suggestions are progressive enhancement: the sidebar form is a normal
 * GET form, so submitting it works without JavaScript and loads the canonical
 * search page. All server-provided strings are escaped before insertion.
 */
(function($) {
    'use strict';

    var SearchWidget = {
        timer: null,
        minLength: 2,
        delay: 300,

        init: function() {
            this.form = $('#ajax-search-form');

            if (this.form.length === 0) {
                return;
            }

            this.input = $('#search-keyword', this.form);
            this.results = $('#search-results', this.form);
            this.error = $('#search-error', this.form);
            this.clear = $('#search-clear', this.form);

            this.labels = (typeof scriptlog_vars !== 'undefined' && scriptlog_vars.search)
                ? scriptlog_vars.search
                : {
                    count: 'Found %count% result(s)',
                    no_results: 'No results found for "%keyword%"',
                    view_all: 'View all %count% results',
                    loading: 'Searching...',
                    error: 'Search is temporarily unavailable. Please try again later.',
                    rate_limited: 'Too many search requests. Please wait a moment and try again.',
                    type_post: 'Article',
                    type_page: 'Page'
                };

            this.searchUrl = (typeof scriptlog_vars !== 'undefined' && scriptlog_vars.search_url)
                ? scriptlog_vars.search_url
                : this.form.attr('action');

            this.bindEvents();
        },

        bindEvents: function() {
            var self = this;

            this.input.on('input', function() {
                clearTimeout(self.timer);
                var keyword = $(this).val().trim();
                self.toggleClear(keyword);

                if (keyword.length < self.minLength) {
                    self.hideResults();
                    return;
                }

                self.timer = setTimeout(function() {
                    self.performSearch(keyword);
                }, self.delay);
            });

            this.clear.on('click', function() {
                clearTimeout(self.timer);
                self.input.val('').trigger('input').trigger('focus');
                self.hideResults();
                self.hideError();
            });

            // Intentionally no submit handler: the native GET form navigates
            // to the server-rendered search page and supports pagination.
            $(document).on('click', function(e) {
                if (!$(e.target).closest('.widget.search').length) {
                    self.hideResults();
                }
            });
        },

        toggleClear: function(keyword) {
            if (this.clear.length === 0) {
                return;
            }
            if (keyword !== '') {
                this.clear.removeAttr('hidden');
            } else {
                this.clear.attr('hidden', 'hidden');
            }
        },

        performSearch: function(keyword) {
            var self = this;

            this.hideError();
            this.showLoading();

            $.ajax({
                url: scriptlog_vars.api_url + '/search',
                type: 'GET',
                data: { q: keyword, type: 'all' },
                dataType: 'json',
                headers: { 'Accept': 'application/json' },
                success: function(response) {
                    if (response.success) {
                        self.displayResults(response.data, keyword);
                    } else {
                        self.showError(response.message || self.labels.error);
                    }
                },
                error: function(xhr) {
                    if (xhr.status === 429) {
                        self.showError(self.labels.rate_limited);
                        return;
                    }
                    self.showError(self.labels.error);
                }
            });
        },

        displayResults: function(data, keyword) {
            var self = this;
            var results = (data && $.isArray(data.results)) ? data.results : [];
            var total = (data && data.total) ? parseInt(data.total, 10) : 0;

            this.hideError();

            if (results.length === 0) {
                this.results.html(
                    '<div class="search-no-results">' + this.format(this.labels.no_results, { keyword: keyword }) + '</div>'
                ).addClass('show');
                return;
            }

            var html = '<div class="search-result-count">' + this.format(this.labels.count, { count: total }) + '</div>';

            $.each(results.slice(0, 10), function(index, item) {
                var typeLabel = item.type === 'page' ? self.labels.type_page : self.labels.type_post;
                html +=
                    '<div class="search-result-item">' +
                        '<a href="' + self.escapeHtml(item.url) + '">' +
                            '<div class="search-result-title">' + self.escapeHtml(item.title) + '</div>' +
                            '<div class="search-result-excerpt">' + self.escapeHtml(item.excerpt) + '</div>' +
                            '<div class="search-result-type">' + self.escapeHtml(typeLabel) + '</div>' +
                        '</a>' +
                    '</div>';
            });

            if (total > results.length && total > 10) {
                html += '<div class="search-result-item search-all-results">' +
                    '<a href="' + self.escapeHtml(self.searchUrl) + '?q=' + encodeURIComponent(keyword) + '">' +
                        self.format(self.labels.view_all, { count: total }) +
                    '</a></div>';
            }

            this.results.html(html).addClass('show');
        },

        showLoading: function() {
            this.results.html(
                '<div class="search-loading"><i class="fa fa-spinner fa-spin"></i> ' +
                this.escapeHtml(this.labels.loading) + '</div>'
            ).addClass('show');
        },

        showError: function(message) {
            this.results.removeClass('show');
            this.error.text(String(message || this.labels.error)).addClass('show');
        },

        hideError: function() {
            this.error.removeClass('show').text('');
        },

        hideResults: function() {
            this.results.removeClass('show');
        },

        format: function(template, params) {
            var value = String(template || '');
            var self = this;
            $.each(params, function(key, replacement) {
                value = value.split('%' + key + '%').join(self.escapeHtml(replacement));
            });
            return value;
        },

        escapeHtml: function(value) {
            if (value === null || typeof value === 'undefined') {
                return '';
            }
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    };

    $(document).ready(function() {
        SearchWidget.init();
    });

})(jQuery);
