<?php

namespace Visol\Viresponsiveimages\ViewHelpers;

/*                                                                        *
 * This script is part of the TYPO3 project - inspiring people to share!  *
 *                                                                        *
 * TYPO3 is free software; you can redistribute it and/or modify it under *
 * the terms of the GNU General Public License version 2 as published by  *
 * the Free Software Foundation.                                          *
 *                                                                        *
 * This script is distributed in the hope that it will be useful, but     *
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHAN-    *
 * TABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General      *
 * Public License for more details.                                       *
 *                                                                        */

use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3Fluid\Fluid\Core\ViewHelper\Exception;

/**
 * Renders the value of a data-bgset attribute for the lazysizes bgset plugin.
 *
 * With config.responsiveImage.fileExtension (e.g. avif) or the fileExtension argument, the value holds a set in that
 * format with its type and a single fallback image in the original format, which browsers without support for the
 * format use:
 *
 * <code>
 * <div class="lazyload" data-bgset="{viresp:backgroundSet(image: file, ratio: '3:2', maxWidth: 1920)}" data-sizes="auto"></div>
 * </code>
 * <output>
 * <div class="lazyload" data-bgset="….avif 480w 320h, ….avif 720w 480h [type: image/avif] | ….jpg 960w 640h" …></div>
 * </output>
 *
 * Without a format it renders the same srcset as the SrcSetViewHelper.
 */
class BackgroundSetViewHelper extends SrcSetViewHelper
{
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('fileExtension', 'string', 'Format of the images, e.g. avif. Defaults to config.responsiveImage.fileExtension, an empty value keeps the format of the original');
        $this->registerArgument('fallbackWidth', 'int', 'Width of the single fallback image. Defaults to config.responsiveImage.fallbackWidth');
    }

    public function render(): string
    {
        if (($this->arguments['src'] === '' && is_null($this->arguments['image'])) || ($this->arguments['src'] !== '' && !is_null($this->arguments['image']))) {
            throw new Exception('You must either specify a string src or a File object.', 1767000001);
        }

        try {
            $picture = $this->srcSetService->getPictureCandidates(
                $this->imageService->getImage($this->arguments['src'], $this->arguments['image'], $this->arguments['treatIdAsReference']),
                $this->srcSetService->parseRatio($this->arguments['ratio']),
                $this->arguments['maxWidth'],
                $this->arguments['maxHeight'],
                $this->arguments['crop'],
                $this->arguments['cropVariant'],
                $this->arguments['sizes'],
                (bool)$this->arguments['absolute'],
                $this->arguments['fileExtension'],
                $this->arguments['fallbackWidth']
            );
        } catch (ResourceDoesNotExistException | \UnexpectedValueException | \RuntimeException | \InvalidArgumentException) {
            // file missing, a folder, outside of a storage or its storage missing
            return '';
        }

        $images = $this->srcSetService->renderSrcSetAttribute($picture['images']);
        if ($picture['type'] === null) {
            return $images;
        }

        return $this->srcSetService->renderSrcSetAttribute($picture['sources']) . ' [type: ' . $picture['type'] . '] | ' . $images;
    }
}
