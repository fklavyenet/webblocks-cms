<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Support\Visitors\VisitorReferrer;

class VisitorReferrerTest extends TestCase
{
  #[Test]
  #[DataProvider('referrers')]
  public function only_url_or_host_syntax_can_supply_a_referrer_host(?string $value, ?string $host): void
  {
    $this->assertSame($host, VisitorReferrer::host($value));
  }

  public static function referrers(): array
  {
    return [
      [null, null], ['', null], ['  ', null],
      ['https://WWW.Example.org:8443/path?q=private#section', 'www.example.org'],
      ['HTTP://Example.org/path', 'example.org'],
      ['//Example.org/path', 'example.org'],
      [' Example.org ', 'example.org'], ['example.org:8080', 'example.org'],
      ['example.org.', 'example.org'], ['localhost', 'localhost'],
      ['https://bücher.example/über?q=private', 'bücher.example'],
      ['BÜCHER.example', 'bücher.example'], ['xn--bcher-kva.example', 'xn--bcher-kva.example'],
      ['https://例え.テスト/path', '例え.テスト'],
      ['http://192.0.2.1:8080/path', '192.0.2.1'],
      ['https://[2001:db8::1]:443/path', '[2001:db8::1]'],
      ['[2001:db8::1]:8080', '[2001:db8::1]'], ['2001:db8::1', '[2001:db8::1]'],
      // Valid hosts/URLs containing attack-related words are not blacklisted.
      ['https://sleep.example/?q=if(now()=sysdate(),sleep(15),0)', 'sleep.example'],
      ['select.example', 'select.example'],
      ['if(now()=sysdate(),sleep(15),0)', null], ["x' OR 1=1 --", null],
      ['%27%20OR%201=1', null], ['<svg/onload=confirm(1)>', null],
      ['javascript:confirm(1)', null], ['data:text/html,test', null],
      ['ftp://example.org/path', null], ['https:///path', null],
      ['/relative/path', null], ['example.org/path', null],
      ['https://good.example\evil.test/path', null],
      ['https://bad host.example/path', null], ["https://example.org/\npath", null],
      ["example.org\0", null], ['https://example.org:99999/', null],
      ['a..example', null], ['example.org..', null], ['-bad.example', null],
      ['bad-.example', null], ['bad_host.example', null],
      [str_repeat('a', 64).'.example', null],
      [implode('.', array_fill(0, 5, str_repeat('a', 63))), null],
    ];
  }
}
