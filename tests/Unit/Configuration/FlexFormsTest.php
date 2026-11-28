<?php

/**
 * Tests of the forms of the plugins
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Unit\Configuration;

use Dom\Element;
use Dom\XMLDocument;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The fields of the plugins explain themselves
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class FlexFormsTest extends UnitTestCase
{
    /**
     * Folder of the forms
     *
     * @var string
     */
    private const string FLEXFORMS = __DIR__ . '/../../../Configuration/FlexForms/';

    /**
     * The help of a field is a text of its own, not the label of a field or an item
     *
     * @return void
     */
    public function testHelpIsNoLabel(): void
    {
        $files = glob(self::FLEXFORMS . '*.xml');
        self::assertNotSame([], $files);
        foreach ((array) $files as $file) {
            $form = XMLDocument::createFromFile((string) $file);
            $labels = array_map(
                static fn(Element $label): string => trim((string) $label->textContent),
                iterator_to_array($form->querySelectorAll('label')),
            );
            foreach ($form->querySelectorAll('description') as $description) {
                self::assertNotContains(trim((string) $description->textContent), $labels, basename((string) $file));
            }
        }
    }
}
