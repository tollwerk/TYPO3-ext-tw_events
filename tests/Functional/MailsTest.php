<?php

/**
 * Every mail of tw_events is accessible in each of its examples
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Functional;

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerExceptionInterface;
use Symfony\Component\Mime\Address;
use Tollwerk\TwBase\Mail\MailDefinition;
use Tollwerk\TwBase\Mail\Mailer;
use Tollwerk\TwBase\Mail\MailInspector;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use UnexpectedValueException;

/**
 * Every mail of tw_events is accessible in each of its examples
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class MailsTest extends FunctionalTestCase
{
    /**
     * Extensions to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = [
        'tollwerk/tw-base',
        'tollwerk/tw-fields',
        'tollwerk/tw-antibot',
        'tollwerk/tw-accounts',
        'tollwerk/tw-events',
    ];

    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor'];

    /**
     * Every example of every mail
     *
     * @return iterable<string, array{string, string}>
     *
     * @throws UnexpectedValueException If the file with the mails is invalid
     */
    public static function examples(): iterable
    {
        foreach (MailDefinition::fromFile(\dirname(__DIR__, 2) . '/Configuration/Mails.php') as $key => $mail) {
            foreach (array_keys($mail->examples) as $example) {
                yield $key . '#' . $example => [$key, $example];
            }
        }
    }

    /**
     * The example composes a mail the inspector of tw_base finds no problem in, with a reason in both parts
     *
     * @param string $key     Key of the mail
     * @param string $example Name of the example
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address of the request is invalid
     * @throws UnexpectedValueException If the mail or the example is missing
     * @throws DBALException If the page of the legal notice cannot be read
     */
    #[Test]
    #[DataProvider('examples')]
    public function exampleIsAccessible(string $key, string $example): void
    {
        $language = new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), ['websiteTitle' => 'Example Website']);
        $request = new ServerRequest('https://example.org/')
            ->withAttribute('language', $language)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $mail = $this->get(Mailer::class)->composeExample($request, $key, $example);

        self::assertSame([], $this->get(MailInspector::class)->inspect($mail));
        self::assertStringContainsString('You get this email because', (string) $mail->getHtmlBody());
        self::assertStringContainsString('You get this email because', (string) $mail->getTextBody());
    }

    /**
     * The text part shows names, titles and the website as they are, not escaped as HTML
     *
     * @param string $key     Key of the mail
     * @param string $example Name of the example
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the address of the request is invalid
     * @throws UnexpectedValueException If the mail or the example is missing
     * @throws DBALException If the page of the legal notice cannot be read
     */
    #[Test]
    #[DataProvider('examples')]
    public function textPartIsNotEscaped(string $key, string $example): void
    {
        $language = new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), ['websiteTitle' => 'Kunst & Kultur']);
        $request = new ServerRequest('https://example.org/')
            ->withAttribute('language', $language)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $mail = MailDefinition::fromFile(\dirname(__DIR__, 2) . '/Configuration/Mails.php')[$key] ?? null;
        $variables = $mail?->examples[$example]->variables ?? [];
        foreach (['name', 'submitter', 'event', 'title'] as $variable) {
            if (!('' !== ($variables[$variable] ?? ''))) {
                continue;
            }

            $variables[$variable] = "Anne O'Neil & Co";
        }

        self::assertNotNull($mail);
        $text = (string) $this->get(Mailer::class)
            ->compose($request, new Address('anne@example.org'), $mail->template, 'Subject', $variables)
            ->getTextBody();
        self::assertStringNotContainsString('&amp;', $text);
        self::assertStringNotContainsString('&#039;', $text);
        self::assertStringContainsString('Kunst & Kultur', $text);
        foreach (['name', 'submitter', 'event', 'title'] as $variable) {
            if (!('' !== ($variables[$variable] ?? ''))) {
                continue;
            }

            self::assertStringContainsString("Anne O'Neil & Co", $text, $variable);
        }
    }
}
