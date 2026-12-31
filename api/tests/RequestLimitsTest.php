<?php

namespace App\Tests;

use App\Entity\Coupon;
use App\Entity\User;
use App\Tests\Support\CheckoutTestCase;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

/** Limits on refused coupon codes, and the protections sent with every API answer. */
final class RequestLimitsTest extends CheckoutTestCase
{
    public function testRefusedCodesAreLimitedButValidOnesAreNotCounted(): void
    {
        $em = $this->em();
        $em->persist(new Coupon('GOOD', 'percent', 10));
        $em->flush();
        $em->getConnection()->executeStatement('UPDATE product SET promotion_price_minor = NULL');

        for ($i = 0; $i < 25; ++$i) self::assertSame(200, $this->apply('GOOD'));
        for ($i = 0; $i < 20; ++$i) self::assertSame(422, $this->apply('WRONG'.$i));
        self::assertSame(429, $this->apply('WRONG'));
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSame(429, $this->apply('GOOD'), 'A right guess must not be revealed after the limit.');

        $this->client->request('GET', '/api/v1/cart');
        self::assertResponseIsSuccessful();
    }

    public function testACustomerSendsAtMostFiveReviewsAnHour(): void
    {
        $em = $this->em();
        $em->getConnection()->executeStatement("DELETE FROM user_account WHERE email = 'reviewer@example.test'");
        $user = (new User('reviewer@example.test'))->setActive(true)->setEmailVerifiedAt(new \DateTimeImmutable());
        $user->setPassword('unused');
        $em->persist($user);
        $em->flush();
        $token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $review = function () use ($token): int {
            $this->client->jsonRequest('POST', '/api/v1/products/'.$this->productId.'/reviews', ['rating' => 5, 'content' => 'A fictional review for this test.'], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

            return $this->client->getResponse()->getStatusCode();
        };
        for ($i = 0; $i < 5; ++$i) self::assertSame(201, $review(), (string) $this->client->getResponse()->getContent());
        self::assertSame(429, $review());
    }

    public function testEveryApiAnswerCarriesTheProtections(): void
    {
        foreach (['/api/v1/cart' => 200, '/api/v1/admin/orders' => 401, '/api/v1/nothing' => 404] as $path => $status) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame($status);
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
            self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
            self::assertResponseNotHasHeader('Strict-Transport-Security', 'Only production is served over https.');
        }
    }

    private function apply(string $code): int
    {
        $this->client->jsonRequest('POST', '/api/v1/cart/coupon', ['code' => $code]);

        return $this->client->getResponse()->getStatusCode();
    }
}
