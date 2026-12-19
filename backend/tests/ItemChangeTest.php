<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ItemChangeTest extends TestCase
{
    public static function cases(): array
    {
        return [
            // created: everything
            'created: name and price' => ['created', ['name', 'price'], true],
            'created: all fields' => ['created', Item::EDIT_FIELDS, true],
            'created: nothing' => ['created', [], true],
            // labeled: only a new label
            'labeled: unlabel' => ['labeled', ['unlabel'], true],
            'labeled: nothing' => ['labeled', [], true],
            'labeled: price' => ['labeled', ['price'], false],
            'labeled: name' => ['labeled', ['name'], false],
            'labeled: unlabel and price' => ['labeled', ['unlabel', 'price'], false],
            'labeled: donation' => ['labeled', ['donation'], false],
            // handed over / sold: nothing
            'transfered: price' => ['transfered', ['price'], false],
            'transfered: unlabel' => ['transfered', ['unlabel'], false],
            'transfered: nothing' => ['transfered', [], true],
            'sold: boxed_as_new' => ['sold', ['boxed_as_new'], false],
            'sold: unlabel' => ['sold', ['unlabel'], false],
            // fields the endpoint ignores do not count
            'labeled: unknown field' => ['labeled', ['unlabel', 'comment'], true],
            'sold: unknown field' => ['sold', ['id'], true],
        ];
    }

    #[DataProvider('cases')]
    public function testChangeAllowed(string $state, array $fields, bool $allowed): void
    {
        $this->assertSame($allowed, Item::isChangeAllowed($state, $fields));
    }

    public function testStateOfANewItem(): void
    {
        $item = new Item();
        $this->assertSame('created', $item->getState());
        $item->setLabeled(new DateTime());
        $this->assertSame('labeled', $item->getState());
        $item->setTransfered(new DateTime());
        $this->assertSame('transfered', $item->getState());
    }
}
