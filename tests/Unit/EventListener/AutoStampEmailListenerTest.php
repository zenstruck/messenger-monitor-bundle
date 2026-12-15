<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Unit\EventListener;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Zenstruck\Messenger\Monitor\EventListener\AutoStampEmailListener;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;

final class AutoStampEmailListenerTest extends TestCase
{
    /** @test */
    public function includes_the_recipient_by_default(): void
    {
        $event = $this->queuedEmail();

        (new AutoStampEmailListener())($event);

        $stamp = $event->getStamps()[0];
        $this->assertInstanceOf(DescriptionStamp::class, $stamp);
        $this->assertSame('"Password reset" to "recipient@example.com"', $stamp->value);
    }

    /** @test */
    public function omits_the_recipient_when_details_are_disabled(): void
    {
        $event = $this->queuedEmail();

        (new AutoStampEmailListener(false))($event);

        $stamp = $event->getStamps()[0];
        $this->assertInstanceOf(DescriptionStamp::class, $stamp);
        $this->assertSame('Password reset', $stamp->value);
    }

    private function queuedEmail(): MessageEvent
    {
        $email = (new Email())
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->subject('Password reset')
            ->text('Body')
        ;

        return new MessageEvent($email, Envelope::create($email), 'test', true);
    }
}
