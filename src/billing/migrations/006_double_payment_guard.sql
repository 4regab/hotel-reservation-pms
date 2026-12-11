-- A second payment for a booking that is already paid is never kept silently.
-- Before: every verified provider payment was recorded as CAPTURED, so two checkout tabs paid at once left two captured payments and no refund.
-- Now: payments of one booking are recorded one at a time, a payment that arrives while another one still holds the booking's money is
-- refunded in full (a refund request in the manager queue), and a paid booking cannot start a new checkout.
-- Re-runnable: every object uses CREATE OR ALTER.

-- A checkout page that can no longer be paid (the booking was paid through another session) is VOID.
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = N'ck_checkout_session_status')
  ALTER TABLE dbo.checkout_session DROP CONSTRAINT ck_checkout_session_status;
GO
ALTER TABLE dbo.checkout_session ADD CONSTRAINT ck_checkout_session_status CHECK (status IN (N'PENDING', N'PAID', N'VOID'));
GO

-- Takes the payment lock of one booking until the transaction ends. Payments of the same booking then run one after the other,
-- so the second one always sees the first one's committed row. The caller must hold a transaction.
CREATE OR ALTER PROCEDURE dbo.usp_payment_lockReservation
  @reservation_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  DECLARE @resource NVARCHAR(255) = N'payment:' + @reservation_id, @rc INT;
  EXEC @rc = sys.sp_getapplock @Resource = @resource, @LockMode = N'Exclusive', @LockOwner = N'Transaction', @LockTimeout = 50000;
  IF @rc < 0 THROW 51000, N'The payment lock for this booking could not be taken', 1;
END;
GO

-- One row (held = 1) when the booking has a captured payment, other than @payment_id, that still holds money:
-- its refunds (waiting or sent) do not add up to the whole payment. No row otherwise. @payment_id NULL = any captured payment.
CREATE OR ALTER PROCEDURE dbo.usp_payment_otherHeld
  @reservation_id NCHAR(36),
  @payment_id     NCHAR(36) = NULL
AS
BEGIN
  SET NOCOUNT ON;
  SELECT TOP (1) 1 AS held
    FROM dbo.payment p
   WHERE p.reservation_id = @reservation_id AND p.status = N'CAPTURED'
     AND (@payment_id IS NULL OR p.payment_id <> @payment_id)
     AND p.amount_minor > COALESCE((SELECT SUM(r.amount_minor) FROM dbo.refund r WHERE r.payment_id = p.payment_id AND r.status IN (N'REQUESTED', N'COMPLETED')), 0);
END;
GO

-- Marks a checkout session as paid. The booking's other pages that still wait for payment become VOID: the booking is paid.
CREATE OR ALTER PROCEDURE dbo.usp_checkout_markPaid
  @session_id NVARCHAR(80)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE checkout_session SET status = N'PAID' WHERE session_id = @session_id;
  UPDATE checkout_session SET status = N'VOID'
   WHERE status = N'PENDING' AND session_id <> @session_id
     AND reservation_id = (SELECT reservation_id FROM checkout_session WHERE session_id = @session_id);
END;
GO
