// National Council polls list: save the voting start (Opens) and closing date/time of one poll from its row (like the Internal Election's list).
$(function () {
    $('body').on('click', '.save-poll-closes-at-btn', function () {
        var id = $(this).data('id');
        var value = $('.poll-closes-at-input[data-id="' + id + '"]').val();
        var opens = $('.poll-opens-at-input[data-id="' + id + '"]').val();

        $.post('/admin/national-council-poll/' + id + '/closes-at', {
            _token: $('meta[name=csrf-token]').attr('content'),
            opens_at: opens,
            closes_at: value
        }).done(function () {
            alert('Voting time saved.\nOpens: ' + (opens ? opens.replace('T', ' ') : 'as soon as published') + '\nCloses: ' + (value ? value.replace('T', ' ') : 'no closing time'));
            if ($.fn.DataTable) { $('table').each(function () { if ($.fn.DataTable.isDataTable(this)) { $(this).DataTable().ajax.reload(null, false); } }); }
        }).fail(function (xhr) {
            console.error('Failed to save the voting time', xhr.status, xhr.responseText);
            var msg = xhr.responseJSON && xhr.responseJSON.message;
            alert(xhr.status === 422 && msg ? msg : 'Failed to save the voting time. See the console for details.');
        });
    });

    // "Show on results page": the tick saves by itself; if it fails it goes back and says so
    $('body').on('change', '.poll-show-results-tick', function () {
        var box = $(this), id = box.data('id'), on = box.is(':checked');

        $.post('/admin/national-council-poll/' + id + '/show-in-results', {
            _token: $('meta[name=csrf-token]').attr('content'),
            show: on ? 1 : 0
        }).fail(function (xhr) {
            box.prop('checked', !on);
            console.error('Failed to save the results tick', xhr.status, xhr.responseText);
            alert('Could not save the tick. Nothing was changed.');
        });
    });
});
