<?php

namespace App\Http\Requests;

/**
 * R10: new dates, guests or rooms for a booked stay (allowed while free cancellation is open).
 */
class ChangeStayDatesRequest extends StayQuoteRequest {}
