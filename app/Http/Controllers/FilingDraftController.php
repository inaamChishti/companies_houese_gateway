<?php
namespace App\Http\Controllers;
use App\Models\FilingDraft;
class FilingDraftController extends Controller {
 public function show(FilingDraft $filingDraft){
  abort_unless($filingDraft->user_id===auth()->id() || auth()->user()->is_admin,404);
  return view('filings.show', ['draft'=>$filingDraft]);
 }
}
