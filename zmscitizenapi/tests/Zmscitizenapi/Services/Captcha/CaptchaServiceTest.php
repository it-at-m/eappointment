<?php
declare(strict_types=1);

namespace BO\Zmscitizenapi\Tests\Services\Security;

use BO\Zmscitizenapi\Services\Captcha\CaptchaService;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CaptchaServiceTest extends TestCase
{
    private CaptchaService $captchaService;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->captchaService = new CaptchaService();
    }

    public function testGetCaptchaReturnsCaptchaDetails(): void
    {
        // Act
        $result = $this->captchaService->getCaptchaDetails();

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('siteKey', $result);
        $this->assertArrayHasKey('captchaChallenge', $result);
        $this->assertArrayHasKey('captchaVerify', $result);
        $this->assertArrayHasKey('captchaEnabled', $result);
    }

    public function testGetCaptchaReturnsExpectedValues(): void
    {
        // Arrange
        $expectedSiteKey = \App::$ALTCHA_CAPTCHA_SITE_KEY;
        $expectedChallengeUrl = \App::$ALTCHA_CAPTCHA_ENDPOINT_CHALLENGE;
        $expectedVerifyUrl = \App::$ALTCHA_CAPTCHA_ENDPOINT_VERIFY;
        $expectedEnabled = \App::$CAPTCHA_ENABLED;

        // Act
        $result = $this->captchaService->getCaptchaDetails();

        // Assert
        $this->assertEquals($expectedSiteKey, $result['siteKey']);
        $this->assertEquals($expectedChallengeUrl, $result['captchaChallenge']);
        $this->assertEquals($expectedVerifyUrl, $result['captchaVerify']);
        $this->assertEquals($expectedEnabled, $result['captchaEnabled']);
    }

    public function testConstructorAcceptsLocalHttpCaptchaEndpoints(): void
    {
        \App::$ALTCHA_CAPTCHA_ENDPOINT_CHALLENGE = 'http://captchaservice:39146/api/v1/captcha/challenge';
        \App::$ALTCHA_CAPTCHA_ENDPOINT_VERIFY = 'http://captchaservice:39146/api/v1/captcha/verify';

        $service = new CaptchaService();
        $details = $service->getCaptchaDetails();

        $this->assertSame(
            'http://captchaservice:39146/api/v1/captcha/challenge',
            $details['captchaChallenge']
        );
        $this->assertSame(
            'http://captchaservice:39146/api/v1/captcha/verify',
            $details['captchaVerify']
        );
    }

    public function testConstructorRejectsNonHttpCaptchaEndpoint(): void
    {
        \App::$ALTCHA_CAPTCHA_ENDPOINT_CHALLENGE = 'ftp://captcha.example/challenge';

        $this->expectException(\InvalidArgumentException::class);
        new CaptchaService();
    }

    public function testConstructorRejectsCaptchaEndpointWithCredentials(): void
    {
        \App::$ALTCHA_CAPTCHA_ENDPOINT_VERIFY = 'https://user:pass@captcha.muenchen.de/api/v1/captcha/verify';

        $this->expectException(\InvalidArgumentException::class);
        new CaptchaService();
    }
}