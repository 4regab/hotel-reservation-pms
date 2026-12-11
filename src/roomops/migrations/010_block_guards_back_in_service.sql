-- A room under a running repair cannot be put "back in service" by hand while the repair block still covers today.
-- Before, housekeeping could press "Back in service" on a room that maintenance had blocked, and the room became sellable again.
-- Re-runnable: CREATE OR ALTER.

-- One row (end_date, reason) when an approved repair block covers @today for the room. No row otherwise.
CREATE OR ALTER PROCEDURE dbo.usp_maintenance_activeForRoom
  @room_id NCHAR(36),
  @today   DATE
AS
BEGIN
  SET NOCOUNT ON;
  SELECT TOP (1) end_date AS endDate, reason
    FROM dbo.maintenance_block
   WHERE room_id = @room_id AND status = N'APPROVED' AND start_date <= @today AND end_date > @today
   ORDER BY end_date DESC;
END;
GO

-- Room numbers follow floors: 1xx is floor 1, 2xx floor 2, 3xx floor 3. Before, rooms 111-120 sat on "floor 2" and 3xx rooms on floors 5 and 6,
-- which does not match the number on the door. Only rooms that are wrong are changed.
UPDATE dbo.room SET floor = CAST(room_number AS INT) / 100
 WHERE room_number NOT LIKE N'%[^0-9]%' AND LEN(room_number) = 3 AND floor <> CAST(room_number AS INT) / 100 AND floor BETWEEN 1 AND 6;
GO
