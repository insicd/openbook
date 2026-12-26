<form method="POST" action="{{ route('actors.block', $actor) }}" @unless ($menu ?? false) class="ob-profile-toolbar__form" @endunless>
    @csrf
    @method($blocking ? 'DELETE' : 'PUT')
    <button @if ($menu ?? false) class="ob-post__menu-item" role="menuitem" @else class="ob-btn ob-btn--ghost ob-btn--small" @endif type="submit"
        @unless ($blocking)
            data-confirm-title="{{ __('openbook.blocks.block') }}"
            data-confirm-body="{{ __('openbook.blocks.confirm') }}"
            data-confirm-submit="{{ __('openbook.blocks.block') }}"
        @endunless
    >
        @if ($menu ?? false)
            <x-icon :name="$blocking ? 'check' : 'ban'" />
        @endif
        {{ __('openbook.blocks.'.($blocking ? 'unblock' : 'block')) }}
    </button>
</form>
