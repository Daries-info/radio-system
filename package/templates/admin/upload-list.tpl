@if($rows !== [])
    <section class="grid panel">
        <div class="grid-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ t('radio.library.file_name') }}</th>
                        <th scope="col">{{ t('radio.library.state_label') }}</th>
                        <th scope="col">{{ t('radio.upload.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td data-label="{{ t('radio.library.file_name') }}"><span class="cell">{{ $row['upload']->name }}</span></td>
                            <td data-label="{{ t('radio.library.state_label') }}">
                                <span class="cell">
                                    <span class="tag tag-{{ $row['upload']->state->value === 'done' ? 'active' : 'off' }}">{{ t(sprintf('radio.upload.state.%s', $row['upload']->state->value)) }}</span>
                                    @if($row['upload']->state->value === 'receiving')
                                        <span class="muted">{{ $row['percent'] }} %</span>
                                    @endif
                                    @if($row['upload']->error !== '')
                                        <span class="muted">{{ t(sprintf('radio.upload.error.%s', $row['upload']->error)) }}</span>
                                    @endif
                                    @if($row['upload']->foundId !== '')
                                        <a href="{{ url(sprintf('%s/title/%s', $path, $row['upload']->foundId)) }}">{{ t('radio.upload.show_title') }}</a>
                                    @endif
                                </span>
                            </td>
                            <td>
                                <span class="cell row">
                                    @if($row['upload']->foundRemoved)
                                        <form method="post" action="{{ url(sprintf('%s/title/%s/restore', $path, $row['upload']->foundId)) }}">
                                            {{ csrf() }}
                                            <button class="btn">{{ t('radio.library.restore') }}</button>
                                        </form>
                                    @endif
                                    @if($row['upload']->state->value === 'failed' && $row['file'])
                                        <form method="post" action="{{ url(sprintf('%s/uploads/%d/retry', $path, $row['upload']->id)) }}">
                                            {{ csrf() }}
                                            <input type="hidden" name="media" value="{{ $media }}">
                                            <button class="btn">{{ t('radio.upload.retry') }}</button>
                                        </form>
                                    @endif
                                    @if($row['upload']->state->value !== 'sending')
                                        <form method="post" action="{{ url(sprintf('%s/uploads/%d/cancel', $path, $row['upload']->id)) }}">
                                            {{ csrf() }}
                                            <input type="hidden" name="media" value="{{ $media }}">
                                            <button class="btn">{{ t('radio.upload.remove') }}</button>
                                        </form>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
