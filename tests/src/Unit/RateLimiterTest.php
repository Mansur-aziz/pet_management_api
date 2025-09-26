<?php

namespace Drupal\Tests\pet_management_api\Unit;

use Drupal\pet_management_api\Service\RateLimiter;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Tests\UnitTestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests the RateLimiter service.
 *
 * @coversDefaultClass \Drupal\pet_management_api\Service\RateLimiter
 * @group pet_management_api
 */
class RateLimiterTest extends UnitTestCase {

  /**
   * The rate limiter service.
   *
   * @var \Drupal\pet_management_api\Service\RateLimiter
   */
  protected $rateLimiter;

  /**
   * Mock state service.
   *
   * @var \Drupal\Core\State\StateInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $state;

  /**
   * Mock current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $currentUser;

  /**
   * Mock logger.
   *
   * @var \Psr\Log\LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->state = $this->createMock(StateInterface::class);
    $this->currentUser = $this->createMock(AccountProxyInterface::class);
    $this->logger = $this->createMock(LoggerInterface::class);
    
    $this->rateLimiter = new RateLimiter($this->state, $this->currentUser, $this->logger);
  }

  /**
   * Tests rate limit bypass for admin users.
   *
   * @covers ::checkLimit
   */
  public function testAdminBypass() {
    $this->currentUser->expects($this->once())
      ->method('id')
      ->willReturn(1);
    
    $this->currentUser->expects($this->never())
      ->method('hasPermission');
    
    // Should not throw exception for admin user
    $this->rateLimiter->checkLimit();
  }

  /**
   * Tests rate limit bypass for users with admin permission.
   *
   * @covers ::checkLimit
   */
  public function testPermissionBypass() {
    $this->currentUser->expects($this->once())
      ->method('id')
      ->willReturn(2);
    
    $this->currentUser->expects($this->once())
      ->method('hasPermission')
      ->with('administer pet management api')
      ->willReturn(TRUE);
    
    // Should not throw exception for user with admin permission
    $this->rateLimiter->checkLimit();
  }

  /**
   * Tests burst limit enforcement.
   *
   * @covers ::checkLimit
   */
  public function testBurstLimitEnforcement() {
    $this->currentUser->expects($this->any())
      ->method('id')
      ->willReturn(2);
    
    $this->currentUser->expects($this->any())
      ->method('hasPermission')
      ->willReturn(FALSE);
    
    // Mock burst limit reached
    $this->state->expects($this->once())
      ->method('get')
      ->willReturn(10); // At burst limit
    
    $this->expectException(TooManyRequestsHttpException::class);
    $this->expectExceptionMessage('Rate limit exceeded. Maximum 10 requests per 10 seconds.');
    
    $this->rateLimiter->checkLimit();
  }

  /**
   * Tests successful rate limit check within limits.
   *
   * @covers ::checkLimit
   */
  public function testWithinLimits() {
    $this->currentUser->expects($this->any())
      ->method('id')
      ->willReturn(2);
    
    $this->currentUser->expects($this->any())
      ->method('hasPermission')
      ->willReturn(FALSE);
    
    // Mock all limits are within bounds
    $this->state->expects($this->any())
      ->method('get')
      ->willReturn(5); // Below all limits
    
    // Should increment counters
    $this->state->expects($this->exactly(3))
      ->method('set');
    
    // Should not throw exception
    $this->rateLimiter->checkLimit();
  }

  /**
   * Tests rate limit status retrieval.
   *
   * @covers ::getStatus
   */
  public function testGetStatus() {
    $this->currentUser->expects($this->once())
      ->method('id')
      ->willReturn(2);
    
    // Mock state values
    $this->state->expects($this->exactly(3))
      ->method('get')
      ->willReturnOnConsecutiveCalls(2, 15, 300); // burst, minute, hour counts
    
    $status = $this->rateLimiter->getStatus();
    
    $this->assertIsArray($status);
    $this->assertEquals(2, $status['user_id']);
    $this->assertArrayHasKey('limits', $status);
    $this->assertArrayHasKey('current_usage', $status);
    $this->assertArrayHasKey('remaining', $status);
    $this->assertArrayHasKey('reset_times', $status);
    
    $this->assertEquals(2, $status['current_usage']['burst']);
    $this->assertEquals(15, $status['current_usage']['minute']);
    $this->assertEquals(300, $status['current_usage']['hour']);
    
    $this->assertEquals(8, $status['remaining']['burst']); // 10 - 2
    $this->assertEquals(45, $status['remaining']['minute']); // 60 - 15
    $this->assertEquals(700, $status['remaining']['hour']); // 1000 - 300
  }

  /**
   * Tests rate limit reset functionality.
   *
   * @covers ::resetLimits
   */
  public function testResetLimits() {
    $this->logger->expects($this->once())
      ->method('info')
      ->with('Rate limits reset for user @user_id', ['@user_id' => 2]);
    
    $this->rateLimiter->resetLimits(2);
  }

  /**
   * Tests cleanup functionality.
   *
   * @covers ::cleanup
   */
  public function testCleanup() {
    $this->logger->expects($this->once())
      ->method('info')
      ->with('Rate limit cleanup completed');
    
    $this->rateLimiter->cleanup();
  }

}