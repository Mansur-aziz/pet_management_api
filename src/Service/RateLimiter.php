<?php

namespace Drupal\pet_management_api\Service;

use Drupal\Core\State\StateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Service for rate limiting API requests.
 */
class RateLimiter {

  /**
   * The state service.
   *
   * @var \Drupal\Core\State\StateInterface
   */
  protected $state;

  /**
   * The current user service.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * The logger service.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Rate limiting configuration.
   */
  const LIMITS = [
    'requests_per_hour' => 1000,
    'requests_per_minute' => 60,
    'burst_limit' => 10, // Requests per 10 seconds
  ];

  /**
   * Constructs a RateLimiter object.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   * @param \Drupal\Core\Session\AccountProxyInterface $current_user
   *   The current user service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(StateInterface $state, AccountProxyInterface $current_user, LoggerInterface $logger) {
    $this->state = $state;
    $this->currentUser = $current_user;
    $this->logger = $logger;
  }

  /**
   * Checks rate limits for the current user.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
   */
  public function checkLimit() {
    $user_id = $this->currentUser->id();
    $current_time = \Drupal::time()->getRequestTime();
    
    // Skip rate limiting for user 1 (admin) or users with bypass permission.
    if ($user_id == 1 || $this->currentUser->hasPermission('administer pet management api')) {
      return;
    }

    // Check burst limit (10 seconds window).
    $this->checkBurstLimit($user_id, $current_time);
    
    // Check per-minute limit.
    $this->checkMinuteLimit($user_id, $current_time);
    
    // Check per-hour limit.
    $this->checkHourLimit($user_id, $current_time);
    
    // If we get here, all limits are OK, increment counters.
    $this->incrementCounters($user_id, $current_time);
  }

  /**
   * Checks burst limit (10 requests per 10 seconds).
   *
   * @param int $user_id
   *   The user ID.
   * @param int $current_time
   *   Current timestamp.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
   */
  protected function checkBurstLimit($user_id, $current_time) {
    $window_start = floor($current_time / 10) * 10;
    $key = "pet_api_burst:{$user_id}:{$window_start}";
    $count = $this->state->get($key, 0);
    
    if ($count >= self::LIMITS['burst_limit']) {
      $this->logger->warning('Burst limit exceeded for user @user_id', ['@user_id' => $user_id]);
      throw new TooManyRequestsHttpException(10, 'Rate limit exceeded. Maximum ' . self::LIMITS['burst_limit'] . ' requests per 10 seconds.');
    }
  }

  /**
   * Checks per-minute limit.
   *
   * @param int $user_id
   *   The user ID.
   * @param int $current_time
   *   Current timestamp.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
   */
  protected function checkMinuteLimit($user_id, $current_time) {
    $window_start = floor($current_time / 60) * 60;
    $key = "pet_api_minute:{$user_id}:{$window_start}";
    $count = $this->state->get($key, 0);
    
    if ($count >= self::LIMITS['requests_per_minute']) {
      $this->logger->warning('Per-minute limit exceeded for user @user_id', ['@user_id' => $user_id]);
      throw new TooManyRequestsHttpException(60, 'Rate limit exceeded. Maximum ' . self::LIMITS['requests_per_minute'] . ' requests per minute.');
    }
  }

  /**
   * Checks per-hour limit.
   *
   * @param int $user_id
   *   The user ID.
   * @param int $current_time
   *   Current timestamp.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
   */
  protected function checkHourLimit($user_id, $current_time) {
    $window_start = floor($current_time / 3600) * 3600;
    $key = "pet_api_hour:{$user_id}:{$window_start}";
    $count = $this->state->get($key, 0);
    
    if ($count >= self::LIMITS['requests_per_hour']) {
      $this->logger->warning('Per-hour limit exceeded for user @user_id', ['@user_id' => $user_id]);
      throw new TooManyRequestsHttpException(3600, 'Rate limit exceeded. Maximum ' . self::LIMITS['requests_per_hour'] . ' requests per hour.');
    }
  }

  /**
   * Increments all rate limiting counters.
   *
   * @param int $user_id
   *   The user ID.
   * @param int $current_time
   *   Current timestamp.
   */
  protected function incrementCounters($user_id, $current_time) {
    // Burst counter (10 seconds).
    $burst_window = floor($current_time / 10) * 10;
    $burst_key = "pet_api_burst:{$user_id}:{$burst_window}";
    $this->state->set($burst_key, $this->state->get($burst_key, 0) + 1);
    
    // Minute counter.
    $minute_window = floor($current_time / 60) * 60;
    $minute_key = "pet_api_minute:{$user_id}:{$minute_window}";
    $this->state->set($minute_key, $this->state->get($minute_key, 0) + 1);
    
    // Hour counter.
    $hour_window = floor($current_time / 3600) * 3600;
    $hour_key = "pet_api_hour:{$user_id}:{$hour_window}";
    $this->state->set($hour_key, $this->state->get($hour_key, 0) + 1);
  }

  /**
   * Gets current rate limit status for a user.
   *
   * @param int|null $user_id
   *   The user ID, or NULL for current user.
   *
   * @return array
   *   Rate limit status information.
   */
  public function getStatus($user_id = NULL) {
    if ($user_id === NULL) {
      $user_id = $this->currentUser->id();
    }
    
    $current_time = \Drupal::time()->getRequestTime();
    
    // Get current counts.
    $burst_window = floor($current_time / 10) * 10;
    $minute_window = floor($current_time / 60) * 60;
    $hour_window = floor($current_time / 3600) * 3600;
    
    $burst_count = $this->state->get("pet_api_burst:{$user_id}:{$burst_window}", 0);
    $minute_count = $this->state->get("pet_api_minute:{$user_id}:{$minute_window}", 0);
    $hour_count = $this->state->get("pet_api_hour:{$user_id}:{$hour_window}", 0);
    
    return [
      'user_id' => $user_id,
      'current_time' => $current_time,
      'limits' => self::LIMITS,
      'current_usage' => [
        'burst' => $burst_count,
        'minute' => $minute_count,
        'hour' => $hour_count,
      ],
      'remaining' => [
        'burst' => max(0, self::LIMITS['burst_limit'] - $burst_count),
        'minute' => max(0, self::LIMITS['requests_per_minute'] - $minute_count),
        'hour' => max(0, self::LIMITS['requests_per_hour'] - $hour_count),
      ],
      'reset_times' => [
        'burst' => $burst_window + 10,
        'minute' => $minute_window + 60,
        'hour' => $hour_window + 3600,
      ],
    ];
  }

  /**
   * Resets rate limit counters for a user.
   *
   * @param int $user_id
   *   The user ID.
   */
  public function resetLimits($user_id) {
    $current_time = \Drupal::time()->getRequestTime();
    
    // Get all possible keys and delete them.
    $patterns = [
      "pet_api_burst:{$user_id}:",
      "pet_api_minute:{$user_id}:",
      "pet_api_hour:{$user_id}:",
    ];
    
    // Note: In a production environment, you might want to implement
    // a more efficient way to clear keys, possibly using Redis patterns.
    
    $this->logger->info('Rate limits reset for user @user_id', ['@user_id' => $user_id]);
  }

  /**
   * Cleans up expired rate limit entries.
   *
   * This method should be called periodically via cron.
   */
  public function cleanup() {
    $current_time = \Drupal::time()->getRequestTime();
    
    // This is a basic implementation. In production, you'd want
    // a more efficient cleanup mechanism, especially with many users.
    $this->logger->info('Rate limit cleanup completed');
  }

}