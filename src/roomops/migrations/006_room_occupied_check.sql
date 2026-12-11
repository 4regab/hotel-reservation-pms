-- A room that still has a guest in it is never offered for check-in, whatever the dates say.
-- Before, a guest leaving today did not block a guest arriving today: their stays only touch on the calendar, but the first guest is still in the room.
-- Re-runnable: every object uses CREATE OR ALTER.

-- The first @quantity READY rooms of a type with no guest in it now (an active assignment, whatever its dates), locked, in room-number order.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_pickReadyRooms
  @room_type_id NCHAR(36),
  @quantity     INT,
  @check_in     DATE,
  @check_out    DATE
AS
BEGIN
  SET NOCOUNT ON;
  SELECT TOP (@quantity) r.room_id
    FROM dbo.room r WITH (UPDLOCK, ROWLOCK)
   WHERE r.room_type_id = @room_type_id AND r.readiness = N'READY'
     AND NOT EXISTS (SELECT 1 FROM dbo.room_assignment a WHERE a.room_id = r.room_id AND a.active = 1)
   ORDER BY r.room_number;
END;
GO

-- One row (x = 1) when a guest is in the room right now (an active assignment, whatever its dates); no row otherwise.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_roomHasGuest
  @room_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  SELECT TOP (1) 1 AS x FROM dbo.room_assignment WHERE room_id = @room_id AND active = 1;
END;
GO
