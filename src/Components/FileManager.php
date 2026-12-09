<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * File manager (elFinder). The connector endpoint runs FileManagerConnector::run().
 *
 * elFinder's own JS and CSS are loaded from assetsUrl() (copy them from
 * vendor/studio-42/elfinder: css, img, js, sounds); jQuery UI comes with the Caelrik
 * chunk, which is loaded only on pages with a file manager.
 */
final class FileManager extends Component
{
    private ?string $url = null;

    private string $assetsUrl = '/elfinder';

    private int $height = 500;

    private string $lang = 'en';

    private string $title = 'File manager';

    private ?string $csrfToken = null;

    private string $csrfHeader = 'X-CSRF-TOKEN';

    public static function name(): string
    {
        return 'filemanager';
    }

    /**
     * The connector: your endpoint that runs elFinder's connector (see FileManagerConfig).
     * Required: render() throws a LogicException without it.
     *
     * @param string $url The connector's URL. It must accept GET and POST.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Where elFinder's own assets are served from: its css/, img/, js/ and sounds/ folders.
     *
     * @param string $url Their base URL: "/elfinder" by default.
     */
    public function assetsUrl(string $url): self
    {
        $this->assetsUrl = rtrim($url, '/');

        return $this;
    }

    /**
     * The file manager's height.
     *
     * @param int $height In pixels: 200 or more; 500 by default.
     * @throws InvalidArgumentException When $height is below 200.
     */
    public function height(int $height): self
    {
        if ($height < 200) {
            throw new InvalidArgumentException('The file manager needs at least 200 px.');
        }

        $this->height = $height;

        return $this;
    }

    /**
     * The language of elFinder's interface, loaded from assetsUrl()/js/i18n/.
     *
     * @param string $lang "en" (the default), "fr", "pt_BR"…: two letters, and a country after "_".
     * @throws InvalidArgumentException When $lang is not of that form.
     */
    public function lang(string $lang): self
    {
        if (preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $lang) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid language "%s".', $lang));
        }

        $this->lang = $lang;

        return $this;
    }

    /**
     * The file manager region's accessible name.
     *
     * @param string $title The name: "File manager" by default.
     */
    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Sends your framework's CSRF token in a header with every request. elFinder adds its own token
     * on top.
     *
     * @param string $token The token: csrf_token() in Laravel, the token manager's in Symfony.
     * @param string $header The header's name: 'X-CSRF-TOKEN' by default, which Laravel reads.
     * @throws InvalidArgumentException When $header is not a valid header name.
     */
    public function csrf(string $token, string $header = 'X-CSRF-TOKEN'): self
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $header) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid header name "%s".', $header));
        }

        $this->csrfToken = $token;
        $this->csrfHeader = $header;

        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'url' => $this->url,
            'assetsUrl' => $this->assetsUrl,
            'height' => $this->height,
            'lang' => $this->lang,
            'csrf' => $this->csrfToken === null ? null : ['header' => $this->csrfHeader, 'token' => $this->csrfToken],
            'options' => $this->options,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        if ($this->url === null) {
            throw new LogicException(sprintf('File manager "%s" has no connector url().', $this->id));
        }

        return Html::tag('div', array_merge($this->rootAttributes(['caelrik-filemanager']), [
            'role' => 'region',
            'aria-label' => $this->title,
        ]), Html::tag('noscript', [], Html::tag('p', [], 'JavaScript is required to use the file manager.')));
    }
}
