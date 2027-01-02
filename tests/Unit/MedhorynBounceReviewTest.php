<?php
namespace Tests\Unit;
use App\Services\Medhoryn\ReplyIntentClassifier;
use PHPUnit\Framework\TestCase;
final class MedhorynBounceReviewTest extends TestCase {
 public function test_hard_bounce_is_review_only(): void {
  $this->assertSame(['intent'=>'hard_bounce_review','review_required'=>true], (new ReplyIntentClassifier)->classify('Delivery failure 5.1.1'));
 }
 public function test_soft_bounce_is_review_only(): void {
  $this->assertSame(['intent'=>'soft_bounce_review','review_required'=>true], (new ReplyIntentClassifier)->classify('Temporary failure 4.2.2'));
 }
}
