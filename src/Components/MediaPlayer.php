<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Url;
use InvalidArgumentException;
use LogicException;

/**
 * A video or audio player: a native <video> or <audio> element (it plays without JavaScript,
 * with the browser's controls), which Plyr gives the same accessible controls in every browser:
 * play, a seek bar, the time, volume, captions, speed, picture in picture and full screen, all
 * with the keyboard and named for screen readers.
 * - captions() and descriptions() add text tracks (WebVTT); transcript() writes the words
 *   under the player, each with a time that plays the media from there (WCAG 1.2).
 * - The player is a figure named by its label.
 *
 *     MediaPlayer::make('intro')->label('Getting started')
 *         ->source('/media/intro.mp4', 'video/mp4')->poster('/media/intro.jpg')
 *         ->captions('/media/intro.en.vtt', 'en', 'English', default: true);
 */
final class MediaPlayer extends Component
{
    public const TYPES = ['video', 'audio'];

    public const LABELS = [
        'transcript' => 'Transcript',
        'playFrom' => 'Play from {time}',
        'unsupported' => 'Your browser cannot play this media.',
        'download' => 'Download it',
    ];

    private string $type = 'video';
    private string $label = '';
    private ?string $poster = null;
    private bool $loop = false;
    private bool $muted = false;

    /** @var list<array{src: string, type: ?string}> */
    private array $sources = [];

    /** @var list<array{kind: string, src: string, srclang: string, label: string, default: bool}> */
    private array $tracks = [];

    /** @var list<array{time: float, text: string, speaker: ?string}> */
    private array $transcript = [];

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'mediaplayer';
    }

    /**
     * A video player (the default).
     */
    public function video(): self
    {
        $this->type = 'video';

        return $this;
    }

    /**
     * An audio player: controls without a picture. Captions, subtitles and descriptions are for
     * video; give an audio player a transcript().
     */
    public function audio(): self
    {
        $this->type = 'audio';

        return $this;
    }

    /**
     * What is played ("Getting started"): it names the player and its controls. Required:
     * render() throws a LogicException without it.
     *
     * @param string $label The name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A file to play. Give several formats (WebM, then MP4): the browser plays the first it can.
     * render() throws a LogicException without one.
     *
     * @param string $url A relative, http or https URL.
     * @param string|null $type Its MIME type ("video/mp4", "audio/mpeg"), so the browser skips the
     *     formats it cannot play without downloading them.
     * @throws InvalidArgumentException When $url is not relative, http or https.
     */
    public function source(string $url, ?string $type = null): self
    {
        $this->sources[] = ['src' => self::url($url), 'type' => $type];

        return $this;
    }

    /**
     * The picture shown before a video plays.
     *
     * @param string $url A relative, http or https URL.
     * @throws InvalidArgumentException When $url is not.
     */
    public function poster(string $url): self
    {
        $this->poster = self::url($url);

        return $this;
    }

    /**
     * Captions: the words and sounds, for people who do not hear them (WCAG 1.2.2). Call it once
     * per language.
     *
     * @param string $url A WebVTT file (.vtt): a relative, http or https URL.
     * @param string $language Its language tag: "en", "fr", "pt-BR".
     * @param string $label Its name in the captions menu ("English").
     * @param bool $default True: on from the start.
     * @throws InvalidArgumentException When $url or $language is invalid.
     */
    public function captions(string $url, string $language, string $label, bool $default = false): self
    {
        return $this->track('captions', $url, $language, $label, $default);
    }

    /**
     * Subtitles: a translation of the words, for people who do not speak the language.
     *
     * @param string $url A WebVTT file (.vtt): a relative, http or https URL.
     * @param string $language Its language tag: "fr".
     * @param string $label Its name in the captions menu ("Français").
     * @param bool $default True: on from the start.
     * @throws InvalidArgumentException When $url or $language is invalid.
     */
    public function subtitles(string $url, string $language, string $label, bool $default = false): self
    {
        return $this->track('subtitles', $url, $language, $label, $default);
    }

    /**
     * Audio descriptions: what is seen, for people who do not see it (WCAG 1.2.5). Browsers
     * expose them to screen readers, which may read them.
     *
     * @param string $url A WebVTT file (.vtt): a relative, http or https URL.
     * @param string $language Its language tag.
     * @param string $label Its name ("English descriptions").
     * @throws InvalidArgumentException When $url or $language is invalid.
     */
    public function descriptions(string $url, string $language, string $label): self
    {
        return $this->track('descriptions', $url, $language, $label, false);
    }

    /**
     * The words under the player (WCAG 1.2.1 for audio), each with a button that plays the media
     * from its time.
     *
     * @param list<array{0: int|float|string, 1: string, 2?: string|null}> $cues The lines, in order:
     *     [time, text] or [time, text, speaker]. The time is in seconds (65) or written "1:05" or
     *     "1:02:03".
     * @throws InvalidArgumentException When a line or a time is invalid.
     */
    public function transcript(array $cues): self
    {
        $this->transcript = [];
        foreach ($cues as $cue) {
            if (!is_array($cue) || !isset($cue[0], $cue[1]) || !is_string($cue[1])) {
                throw new InvalidArgumentException('A transcript line is [time, text] or [time, text, speaker].');
            }
            $this->transcript[] = ['time' => self::seconds($cue[0]), 'text' => $cue[1], 'speaker' => $cue[2] ?? null];
        }

        return $this;
    }

    /**
     * Plays again from the start at the end.
     *
     * @param bool $loop True to loop; false (the default) not to.
     */
    public function loop(bool $loop = true): self
    {
        $this->loop = $loop;

        return $this;
    }

    /**
     * Starts muted, for a background video. The player never plays on its own: autoplay moves and
     * sounds without warning (WCAG 1.4.2, 2.2.2).
     *
     * @param bool $muted True to start muted.
     */
    public function muted(bool $muted = true): self
    {
        $this->muted = $muted;

        return $this;
    }

    /**
     * Translates the player's texts: 'transcript' (the transcript's heading), 'playFrom' (its
     * buttons, with {time}), 'unsupported' and 'download' (shown when the browser cannot play it).
     * Plyr's own texts are translated with options(['i18n' => [...]]).
     *
     * @param array<string, string> $labels Text by key.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf('Unknown media player label "%s".', $key));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        return [
            'title' => $this->label,
            'labels' => ['playFrom' => $this->labels['playFrom']],
            'options' => $this->options,
        ];
    }

    public function render(): string
    {
        if ($this->sources === []) {
            throw new LogicException(sprintf('Media player "%s" needs a source().', $this->id));
        }
        if (trim($this->label) === '') {
            throw new LogicException(sprintf('Media player "%s" needs a label.', $this->id));
        }

        $content = '';
        foreach ($this->sources as $source) {
            $content .= Html::tag('source', ['src' => $source['src'], 'type' => $source['type']]);
        }
        foreach ($this->tracks as $track) {
            $content .= Html::tag('track', $track);
        }
        $content .= Html::tag('p', [], Html::escape($this->labels['unsupported']) . ' ' . Html::tag(
            'a',
            ['href' => $this->sources[0]['src'], 'download' => true],
            Html::escape($this->labels['download']),
        ));

        $media = Html::tag($this->type, [
            'class' => 'caelrik-media-element',
            'controls' => true,
            'preload' => 'metadata',
            'playsinline' => $this->type === 'video',
            'poster' => $this->type === 'video' ? $this->poster : null,
            'loop' => $this->loop,
            'muted' => $this->muted,
            'aria-label' => $this->label,
        ], $content);

        return Html::tag(
            'figure',
            $this->rootAttributes(['caelrik-media', 'caelrik-media-' . $this->type]),
            Html::tag('div', ['class' => 'caelrik-media-frame'], $media)
                . Html::tag('figcaption', ['class' => 'caelrik-media-caption'], Html::escape($this->label))
                . $this->renderTranscript(),
        );
    }

    private function renderTranscript(): string
    {
        if ($this->transcript === []) {
            return '';
        }
        $items = '';
        foreach ($this->transcript as $cue) {
            $speaker = $cue['speaker'] === null
                ? ''
                : Html::tag('span', ['class' => 'caelrik-media-speaker'], Html::escape($cue['speaker'])) . ' ';
            $seconds = self::number($cue['time']);
            $time = Html::tag(
                'time',
                ['class' => 'caelrik-media-time', 'datetime' => 'PT' . $seconds . 'S'],
                self::clock($cue['time']),
            );
            $words = Html::tag('span', ['class' => 'caelrik-media-words'], $speaker . Html::escape($cue['text']));
            $items .= Html::tag('li', ['class' => 'caelrik-media-cue', 'data-time' => $seconds], $time . ' ' . $words);
        }

        return Html::tag(
            'details',
            ['class' => 'caelrik-media-transcript'],
            Html::tag('summary', [], Html::escape($this->labels['transcript']))
                . Html::tag('ol', ['class' => 'caelrik-media-cues'], $items),
        );
    }

    private function track(string $kind, string $url, string $language, string $label, bool $default): self
    {
        if (preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $language) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a language tag.', $language));
        }
        if ($default) {
            foreach ($this->tracks as $index => $track) {
                $this->tracks[$index]['default'] = false;
            }
        }
        $this->tracks[] = [
            'kind' => $kind,
            'src' => self::url($url),
            'srclang' => $language,
            'label' => $label,
            'default' => $default,
        ];

        return $this;
    }

    private static function url(string $url): string
    {
        $safe = Url::safe($url);
        if ($safe === null) {
            throw new InvalidArgumentException('A media player takes relative, http or https URLs.');
        }

        return $safe;
    }

    private static function seconds(int|float|string $time): float
    {
        if (is_string($time)) {
            if (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2}(?:\.\d+)?)$/', $time, $parts) !== 1) {
                throw new InvalidArgumentException(sprintf('"%s" is not a time such as 1:05 or 1:02:03.', $time));
            }

            return (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (float) $parts[3];
        }
        if ($time < 0) {
            throw new InvalidArgumentException('A time is not negative.');
        }

        return (float) $time;
    }

    /** 65 → "1:05", 3723 → "1:02:03". */
    private static function clock(float $seconds): string
    {
        $whole = (int) floor($seconds);
        $hours = intdiv($whole, 3600);
        $minutes = intdiv($whole % 3600, 60);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $whole % 60)
            : sprintf('%d:%02d', $minutes, $whole % 60);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }
}
