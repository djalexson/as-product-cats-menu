jQuery(function ($) {
    'use strict';

    function showNotice(message, type) {
        var variant = type || 'success';
        var $notice = $('<div>', {
            'class': 'notice notice-' + variant + ' is-dismissible',
            html: '<p>' + message + '</p>'
        });

        $('#as-pcm-ajax-notice').html($notice).show();

        if (!$notice.find('.notice-dismiss').length) {
            $notice.append('<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss</span></button>');
        }

        $notice.on('click', '.notice-dismiss', function () {
            $notice.fadeOut(300, function () {
                $(this).remove();
            });
        });

        setTimeout(function () {
            $notice.fadeOut(300, function () {
                $(this).remove();
            });
        }, 5000);

        $('html, body').animate({
            scrollTop: $('#as-pcm-ajax-notice').offset().top - 32
        }, 300);
    }

    function updateSortButtonState() {
        var $sortButton = $('.as-pcm-action-btn[data-action="sort_menu"]');
        var $checkboxes = $('.as-pcm-lang-checkbox');
        
        if ($checkboxes.length === 0) {
            return;
        }

        var hasChecked = $checkboxes.filter(':checked').length > 0;
        $sortButton.prop('disabled', !hasChecked);
    }

    $('.as-pcm-lang-checkbox').on('change', function () {
        updateSortButtonState();
    });

    updateSortButtonState();

    $('.as-pcm-action-btn').on('click', function (event) {
        event.preventDefault();

        var $button = $(this);
        
        if ($button.prop('disabled')) {
            return;
        }
        
        var action = $button.data('action');
        var originalText = $button.text();

        if (action === 'cleanup_all_menus' && !confirm(asPcmData.i18n.confirm_cleanup)) {
            return;
        }

        if (action === 'sort_menu' && !confirm(asPcmData.i18n.confirm_sort)) {
            return;
        }

        var ajaxData = {
            action: 'as_pcm_' + action,
            nonce: asPcmData.nonce
        };

        // Если сортировка - собираем выбранные языки
        if (action === 'sort_menu') {
            var selectedLangs = [];
            $('.as-pcm-lang-checkbox:checked').each(function() {
                selectedLangs.push($(this).val());
            });

            if (selectedLangs.length === 0) {
                showNotice(asPcmData.i18n.no_langs_selected || 'Please select at least one language.', 'error');
                return;
            }

            ajaxData.langs = selectedLangs;
        }

        $button.prop('disabled', true).text(asPcmData.i18n.processing);

        $.ajax({
            url: asPcmData.ajax_url,
            type: 'POST',
            data: ajaxData
        }).done(function (response) {
            if (response && response.success) {
                showNotice(response.data.message, 'success');
            } else {
                var message = response && response.data && response.data.message ? response.data.message : asPcmData.i18n.error;
                showNotice(message, 'error');
            }
        }).fail(function () {
            showNotice(asPcmData.i18n.error, 'error');
        }).always(function () {
            $button.prop('disabled', false).text(originalText);
            updateSortButtonState();
        });
    });

    var $settingsForm = $('.wrap form[method="post"]');
    if ($settingsForm.length) {
        $settingsForm.on('submit', function () {
            sessionStorage.setItem('as_pcm_settings_saved', '1');
        });
    }

    if (sessionStorage.getItem('as_pcm_settings_saved') === '1') {
        sessionStorage.removeItem('as_pcm_settings_saved');
        setTimeout(function () {
            showNotice(asPcmData.i18n.settings_saved, 'success');
        }, 100);
    }
});
