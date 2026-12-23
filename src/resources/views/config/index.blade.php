@extends('web::layouts.grids.12')

@section('title', 'Settings')
@section('page_header', 'Settings')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/discordpings/css/vendor/dataTables.bootstrap4.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/discordpings/css/discord-pings.css') }}?v=7">
@endpush

@section('full')
@php
    // In the order someone setting the plugin up needs them.
    $settingsGroups = [
        ['fab fa-discord', 'Discord', [
            ['webhooks', 'fas fa-link', 'Webhooks'],
            ['roles', 'fas fa-user-tag', 'Roles'],
            ['channels', 'fas fa-hashtag', 'Channels'],
        ]],
        ['fas fa-rocket', 'Fleets', [
            ['stagings', 'fas fa-map-marker-alt', 'Staging Locations'],
            ['pap-types', 'fas fa-tag', 'PAP Types'],
            ['send-form', 'fas fa-paper-plane', 'Send Form'],
        ]],
        ['fas fa-bell', 'Alerts', [
            ['structure-timers', 'fas fa-satellite-dish', 'Structure Timers'],
            ['routing-map', 'fas fa-route', 'Routing Map'],
        ]],
        ['fas fa-users', 'Members', [
            ['ping-requests', 'fas fa-hand-paper', 'Ping Requests'],
        ]],
    ];
@endphp
<div class="discord-pings-wrapper">
    <div class="row">
        <div class="col-lg-3">
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-cog"></i> Settings</h3>
                </div>
                <div class="card-body p-0">
                    <ul class="nav nav-pills flex-column dp-settings-nav">
                        @foreach ($settingsGroups as [$groupIcon, $groupLabel, $groupSections])
                            <li class="nav-header"><i class="{{ $groupIcon }}"></i> {{ $groupLabel }}</li>
                            @foreach ($groupSections as [$sectionId, $sectionIcon, $sectionLabel])
                                <li class="nav-item">
                                    <a href="#{{ $sectionId }}" class="nav-link {{ $sectionId === 'webhooks' ? 'active' : '' }}" data-section="{{ $sectionId }}">
                                        <i class="{{ $sectionIcon }}"></i> {{ $sectionLabel }}
                                    </a>
                                </li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            </div>

            @include('discordpings::config.partials.status')
        </div>

        <div class="col-lg-9">
            @foreach ($settingsGroups as [$groupIcon, $groupLabel, $groupSections])
                @foreach ($groupSections as [$sectionId, $sectionIcon, $sectionLabel])
                    <div class="dp-settings-section {{ $sectionId === 'webhooks' ? 'active' : '' }}" id="dp-section-{{ $sectionId }}">
                        @include('discordpings::config.sections.' . $sectionId)
                    </div>
                @endforeach
            @endforeach
        </div>
    </div>
</div>

@include('discordpings::config.partials.webhook-modal')
@stop

@push('javascript')
<script src="{{ asset('vendor/discordpings/js/vendor/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('vendor/discordpings/js/vendor/dataTables.bootstrap4.min.js') }}"></script>
<script>
$(document).ready(function() {
    // Sections switch in place and the address keeps the open one, so a save
    // comes back to it and a reload stays on it.
    function show(section) {
        // Addresses from before the side menu end in -tab.
        section = String(section || '').replace(/-tab$/, '');
        if (!/^[a-z-]+$/.test(section) || !document.getElementById('dp-section-' + section)) {
            section = 'webhooks';
        }
        $('.dp-settings-nav .nav-link').removeClass('active').filter('[data-section="' + section + '"]').addClass('active');
        $('.dp-settings-section').removeClass('active');
        $('#dp-section-' + section).addClass('active');
        // A table built while its section was hidden measured every column as zero wide.
        $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    }

    $('.dp-settings-nav .nav-link').on('click', function (e) {
        e.preventDefault();
        show($(this).data('section'));
        history.replaceState(null, '', '#' + $(this).data('section'));
    });
    $(window).on('hashchange', function () { show(location.hash.substring(1)); });

    // AdminLTE's content wrapper is a stacking context of its own, so a modal left inside it sits under its backdrop and takes no clicks.
    $(document).on('show.bs.modal', '#addPapTypeModal, #addRoleModal, #addChannelModal, #addStagingModal', function () {
        if (!$(this).parent().is('body')) {
            $(this).appendTo('body');
        }
    });

    var dtOptions = {
        pageLength: 25,
        language: {
            search: '_INPUT_',
            searchPlaceholder: 'Search...',
            emptyTable: 'No entries configured'
        },
        columnDefs: [
            { orderable: false, targets: -1 }
        ]
    };

    $('#configWebhooksTable').DataTable(dtOptions);
    $('#configRolesTable').DataTable(dtOptions);
    $('#configChannelsTable').DataTable(dtOptions);
    $('#configStagingsTable').DataTable(dtOptions);
    $('#configPapTypesTable').DataTable(dtOptions);

    show(location.hash.substring(1));

    // The tables page their rows in and out, so these listen on the document.
    $(document).on('click', '.js-settings-post', function () {
        var $btn = $(this).prop('disabled', true);

        $.post($btn.data('url'), { _token: '{{ csrf_token() }}' })
            .done(function () { location.reload(); })
            .fail(function () {
                $btn.prop('disabled', false);
                alert($btn.data('failed'));
            });
    });

    $(document).on('click', '.copy-btn', function () {
        var $btn = $(this);

        navigator.clipboard.writeText($btn.attr('data-copy')).then(function () {
            $btn.removeClass('fa-copy').addClass('fa-check text-success');
            setTimeout(function () {
                $btn.removeClass('fa-check text-success').addClass('fa-copy');
            }, 2000);
        });
    });

    $(document).on('click', '.js-webhook-test', function () {
        var $btn = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

        $.post($btn.data('url'), { _token: '{{ csrf_token() }}' })
            .done(function () {
                $btn.html('<i class="fas fa-check text-success"></i>');
                alert('Test successful! Check your Discord channel.');
            })
            .fail(function () {
                $btn.html('<i class="fas fa-times text-danger"></i>');
                alert('Test failed! Please check the webhook URL.');
            })
            .always(function () {
                setTimeout(function () {
                    $btn.prop('disabled', false).html('<i class="fas fa-vial"></i>');
                }, 3000);
            });
    });

    // Add Role modal: connector quick-pick pre-fills name + snowflake when
    // the operator selects one of the suggested roles. Manual entry still
    // works as the always-available fallback (just don't pick from the
    // dropdown).
    $('#rolePickerSelect').on('change', function() {
        var $option = $(this).find(':selected');
        var snowflake = $option.val();
        var name = $option.data('name');
        if (snowflake) {
            $('#addRoleSnowflake').val(snowflake);
            if (name && !$('#addRoleName').val()) {
                $('#addRoleName').val(name);
            }
        }
    });

    // Switching an alert off dims what it does, not its name.
    $('.js-feature-toggle').on('change', function () {
        $(this).closest('.dp-feature').attr('data-enabled', this.checked ? '1' : '0');
    });
});
</script>
@endpush
