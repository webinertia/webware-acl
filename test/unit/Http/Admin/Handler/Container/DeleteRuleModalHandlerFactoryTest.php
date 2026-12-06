<?php

declare(strict_types=1);

namespace WebwareTest\Acl\Http\Admin\Handler\Container;

use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Webware\Acl\Http\Admin\Handler\Container\DeleteRuleModalHandlerFactory;
use Webware\Acl\Http\Admin\Handler\DeleteRuleModalHandler;

#[CoversClass(DeleteRuleModalHandlerFactory::class)]
final class DeleteRuleModalHandlerFactoryTest extends TestCase
{
    #[Test]
    public function invokeBuildsHandler(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container
            ->method('get')
            ->willReturnMap([
                [TemplateRendererInterface::class, $this->createStub(TemplateRendererInterface::class)],
            ]);

        self::assertInstanceOf(DeleteRuleModalHandler::class, new DeleteRuleModalHandlerFactory()($container));
    }
}
