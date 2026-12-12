<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * Copyright (c) 2014 Cees-Jan Kiewiet
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */

namespace Cake\TwigView\Twig;

use Cake\Core\App;
use Cake\Core\Plugin;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;
use function Cake\Core\pluginSplit;

/**
 * Template file loader.
 *
 * Supports loading files from template paths and plugins.
 */
class FileLoader implements LoaderInterface
{
    /**
     * @var array<string>
     */
    protected array $extensions;

    /**
     * @param array<string> $extensions Template file extensions
     */
    public function __construct(array $extensions)
    {
        $this->extensions = $extensions;
    }

    /**
     * @inheritDoc
     */
    public function getSourceContext(string $name): Source
    {
        $path = $this->findTemplate($name);

        return new Source((string)file_get_contents($path), $name, $path);
    }

    /**
     * @inheritDoc
     */
    public function getCacheKey(string $name): string
    {
        return $this->findTemplate($name);
    }

    /**
     * @inheritDoc
     */
    public function isFresh(string $name, int $time): bool
    {
        $path = $this->findTemplate($name);

        return filemtime($path) < $time;
    }

    /**
     * @inheritDoc
     */
    public function exists(string $name)
    {
        try {
            $this->findTemplate($name);
        } catch (LoaderError) {
            return false;
        }

        return true;
    }

    /**
     * @param string $name Template name
     * @return string
     */
    public function findTemplate(string $name): string
    {
        $templatePaths = App::path('templates');
        if (file_exists($name)) {
            $name = str_replace('//', '/', $name);
            // Check both app template paths and all plugins,
            // as template from element() end up here too.
            // We also need to protect against `{% include var_name %}`
            // where var_name is request data.
            foreach ($templatePaths as $templatePath) {
                $path = $this->checkTemplatePath($name, $templatePath);
                if ($path !== null) {
                    return $path;
                }
            }
            foreach (Plugin::loaded() as $pluginName) {
                $pluginPath = Plugin::templatePath($pluginName);
                $path = $this->checkTemplatePath($name, $pluginPath);
                if ($path !== null) {
                    return $path;
                }
            }

            throw $this->loaderError($name, $templatePaths);
        }

        [$plugin, $name] = pluginSplit($name);
        $name = str_replace('/', DIRECTORY_SEPARATOR, $name);

        if ($plugin !== null) {
            $templatePath = Plugin::templatePath($plugin);
            $path = $this->checkExtensions($templatePath . $name);
            $path = $this->checkTemplatePath($path, $templatePath);
            if ($path !== null) {
                return $path;
            }
            $error = "Could not find template `{$name}` in plugin `{$plugin}` in these paths:\n\n"
                . "- `{$templatePath}`\n";
            throw new LoaderError($error);
        }

        foreach ($templatePaths as $templatePath) {
            $path = $this->checkExtensions($templatePath . $name);
            $path = $this->checkTemplatePath($path, $templatePath);
            if ($path !== null) {
                return $path;
            }
        }
        throw $this->loaderError($name, $templatePaths);
    }

    /**
     * Create a LoaderError with template path list in the message.
     *
     * @param string $name The name of the template that could not be found.
     * @param array $templatePaths List of template paths that were searched
     * @return \Twig\Error\LoaderError
     */
    protected function loaderError(string $name, array $templatePaths): LoaderError
    {
        $error = "Could not find template `{$name}` in these paths:\n\n";
        foreach ($templatePaths as $templatePath) {
            $error .= "- `{$templatePath}`\n";
        }

        return new LoaderError($error);
    }

    /**
     * Resolve a template name to a file name with one of the configured extensions.
     *
     * @param string $partial Template path excluding extension
     * @return ?string The template path with an extension or null
     */
    public function checkExtensions(string $partial): ?string
    {
        foreach ($this->extensions as $extension) {
            $path = $partial . $extension;
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Validate that the path to a template is within a configured templatePath
     *
     * @param ?string $path The non-canonicalized path to a template.
     * @param string $templatePath A template path to check containment with.
     * @return ?string
     */
    protected function checkTemplatePath(?string $path, string $templatePath): ?string
    {
        if ($path === null) {
            return null;
        }
        $path = realpath($path);
        if ($path === false) {
            return null;
        }
        if (str_starts_with($path, $templatePath)) {
            return $path;
        }

        return null;
    }
}
