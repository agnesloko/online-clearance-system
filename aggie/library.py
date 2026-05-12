import random
import mysql.connector
from datetime import datetime, timedelta

# Database connection configuration
db_config = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'clearance'
}

# Hostels configuration
HOSTELS = {
    'male': ['Turkwel', 'Elementaita'],
    'female': ['Vickie', 'Yatta']
}

# Rooms per hostel (Room numbers)
ROOMS_PER_HOSTEL = {
    'Turkwel': ['101', '102', '103', '104', '105', '106', '107', '108', '109', '110'],
    'Elementaita': ['201', '202', '203', '204', '205', '206', '207', '208', '209', '210'],
    'Vickie': ['301', '302', '303', '304', '305', '306', '307', '308', '309', '310'],
    'Yatta': ['401', '402', '403', '404', '405', '406', '407', '408', '409', '410']
}

# Accommodation items
ACCOMMODATION_ITEMS = [
    {'name': 'Room Key', 'value': 500},
    {'name': 'Mattress', 'value': 3000},
    {'name': 'Dustbin', 'value': 300},
    {'name': 'Bed', 'value': 5000},
    {'name': 'Study Table', 'value': 2000},
    {'name': 'Chair', 'value': 1000}
]

def get_student_gender(reg_number):
    """Determine student gender based on registration number pattern"""
    try:
        parts = reg_number.split('/')
        if len(parts) >= 2:
            # Extract the numeric part from reg_number
            num_str = parts[1]
            # Handle cases where it might have leading zeros
            num = int(num_str) if num_str.isdigit() else hash(num_str) % 100
            return 'male' if num % 2 == 0 else 'female'
    except:
        pass
    return random.choice(['male', 'female'])

def get_accommodation_status():
    """
    For first year students: 75% chance of accommodation
    """
    return random.random() < 0.75

def get_hostel_and_room(gender, semester):
    """Assign hostel and room based on gender and semester"""
    if gender == 'male':
        # Turkwel for semester 1, Elementaita for semester 2
        hostel_name = 'Turkwel' if semester == 1 else 'Elementaita'
    else:
        # Vickie for semester 1, Yatta for semester 2
        hostel_name = 'Vickie' if semester == 1 else 'Yatta'
    
    # Get available rooms for this hostel
    rooms = ROOMS_PER_HOSTEL.get(hostel_name, ['101'])
    room_number = random.choice(rooms)
    
    return hostel_name, room_number

def create_hostels_and_rooms(connection):
    """Create hostels and rooms"""
    cursor = connection.cursor()
    
    # Disable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 0")
    
    # Clear existing data
    cursor.execute("TRUNCATE TABLE accommodation_issued_items")
    cursor.execute("TRUNCATE TABLE student_accommodation")
    cursor.execute("TRUNCATE TABLE rooms")
    cursor.execute("TRUNCATE TABLE hostels")
    
    # Re-enable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 1")
    
    # Insert hostels
    hostel_ids = {}
    for gender, hostel_list in HOSTELS.items():
        for hostel in hostel_list:
            cursor.execute("""
                INSERT INTO hostels (hostel_name, hostel_type, capacity)
                VALUES (%s, %s, %s)
            """, (hostel, gender, 40))
            hostel_ids[hostel] = cursor.lastrowid
    
    # Insert rooms
    for hostel_name, rooms in ROOMS_PER_HOSTEL.items():
        hostel_id = hostel_ids.get(hostel_name)
        if hostel_id:
            for room in rooms:
                cursor.execute("""
                    INSERT INTO rooms (hostel_id, room_number, capacity)
                    VALUES (%s, %s, %s)
                """, (hostel_id, room, 4))
    
    connection.commit()
    print(f"Inserted {len(HOSTELS['male']) + len(HOSTELS['female'])} hostels and rooms")
    cursor.close()

def create_accommodation_items(connection):
    """Create accommodation items"""
    cursor = connection.cursor()
    
    for item in ACCOMMODATION_ITEMS:
        cursor.execute("""
            INSERT INTO accommodation_items (item_name, item_value)
            VALUES (%s, %s)
        """, (item['name'], item['value']))
    
    connection.commit()
    print(f"Inserted {len(ACCOMMODATION_ITEMS)} accommodation items")
    cursor.close()

def get_all_students(connection):
    """Fetch all students from database"""
    cursor = connection.cursor(dictionary=True)
    cursor.execute("SELECT reg_number, first_name, last_name, year_of_study FROM students")
    students = cursor.fetchall()
    cursor.close()
    return students

def populate_student_accommodation(connection):
    """Populate student accommodation records for when they were in FIRST YEAR"""
    cursor = connection.cursor()
    
    students = get_all_students(connection)
    total_accommodated = 0
    total_records = 0
    
    # Get hostel IDs
    cursor.execute("SELECT hostel_name, id FROM hostels")
    hostels = {row[0]: row[1] for row in cursor.fetchall()}
    
    # Get room IDs
    cursor.execute("SELECT id, room_number, hostel_id FROM rooms")
    rooms_data = cursor.fetchall()
    
    # Create mapping of room_number to id
    room_ids = {}
    for room_id, room_number, hostel_id in rooms_data:
        room_ids[(room_number, hostel_id)] = room_id
    
    for student in students:
        reg_number = student['reg_number']
        # Students are now in 4th year, so their first year was 3 years ago
        year_of_study_at_accommodation = 1  # They were in first year
        
        # Determine gender
        gender = get_student_gender(reg_number)
        
        # For each semester in first year
        for semester in [1, 2]:
            # Check if student got accommodation in first year (75% chance)
            is_accommodated = get_accommodation_status()
            
            if is_accommodated:
                # Assign hostel and room for first year
                hostel_name, room_number = get_hostel_and_room(gender, semester)
                hostel_id = hostels.get(hostel_name)
                room_id = room_ids.get((room_number, hostel_id))
                
                cursor.execute("""
                    INSERT INTO student_accommodation 
                    (reg_number, year_of_study, semester, hostel_id, room_id, room_number, is_accommodated)
                    VALUES (%s, %s, %s, %s, %s, %s, %s)
                """, (reg_number, year_of_study_at_accommodation, semester, hostel_id, room_id, room_number, True))
                
                total_accommodated += 1
                
                # Issue accommodation items for this student (for first year)
                issue_accommodation_items(cursor, reg_number, semester, year_of_study_at_accommodation)
            else:
                # Not accommodated in first year
                cursor.execute("""
                    INSERT INTO student_accommodation 
                    (reg_number, year_of_study, semester, is_accommodated)
                    VALUES (%s, %s, %s, %s)
                """, (reg_number, year_of_study_at_accommodation, semester, False))
            
            total_records += 1
    
    connection.commit()
    print(f"Created {total_records} accommodation records")
    print(f"Students accommodated in first year: {total_accommodated}")
    cursor.close()

def issue_accommodation_items(cursor, reg_number, semester, year_of_study):
    """Issue accommodation items to students (only for first year)"""
    # Get items
    cursor.execute("SELECT id, item_name, item_value FROM accommodation_items")
    items = cursor.fetchall()
    
    # Only issue items for first year students
    if year_of_study != 1:
        return
    
    # Issue all 6 items to each accommodated student
    for item in items:
        # Issue date based on first year dates (2022)
        if semester == 1:
            # First semester starts August 2022
            issue_date = datetime(2022, 8, 15) + timedelta(days=random.randint(0, 30))
            semester_end = datetime(2022, 12, 15)
        else:
            # Second semester starts January 2023
            issue_date = datetime(2023, 1, 10) + timedelta(days=random.randint(0, 30))
            semester_end = datetime(2023, 5, 20)
        
        # Determine if returned (85% return rate)
        returned = random.random() < 0.85
        returned_date = None
        status = 'issued'
        fine_amount = 0
        
        if returned:
            # Return at end of semester
            if semester == 1:
                return_date = datetime(2022, 12, 10) + timedelta(days=random.randint(-10, 10))
            else:
                return_date = datetime(2023, 5, 15) + timedelta(days=random.randint(-10, 10))
            
            returned_date = return_date
            status = 'returned'
            
            # Check if returned late
            if return_date > semester_end:
                days_overdue = (return_date - semester_end).days
                fine_amount = days_overdue * 30  # KES 30 per day
                status = 'overdue'
        else:
            # Not returned - calculate fine from semester end to now
            days_overdue = (datetime.now() - semester_end).days
            if days_overdue > 0:
                fine_amount = days_overdue * 30
                status = 'overdue'
        
        cursor.execute("""
            INSERT INTO accommodation_issued_items 
            (reg_number, item_id, item_name, issued_date, returned_date, status, fine_amount)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (reg_number, item[0], item[1], issue_date.date(), 
              returned_date.date() if returned_date else None, status, fine_amount))

def update_finance_table(connection):
    """Update finance_table with accommodation fines"""
    cursor = connection.cursor()
    
    # Check if hostel_fine column exists, if not add it
    try:
        cursor.execute("SHOW COLUMNS FROM finance_table LIKE 'hostel_fine'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE finance_table ADD COLUMN hostel_fine DECIMAL(10,2) DEFAULT 0")
    except:
        pass
    
    # Reset hostel_fine for all students to 0
    cursor.execute("UPDATE finance_table SET hostel_fine = 0")
    
    # Get all students with unpaid accommodation fines
    cursor.execute("""
        SELECT aii.reg_number, SUM(aii.fine_amount) as total_fine
        FROM accommodation_issued_items aii
        WHERE aii.status = 'overdue' AND aii.fine_amount > 0
        GROUP BY aii.reg_number
    """)
    students_with_fines = cursor.fetchall()
    
    # Update finance_table
    for reg_number, total_fine in students_with_fines:
        cursor.execute("""
            UPDATE finance_table 
            SET hostel_fine = %s
            WHERE reg_number = %s
        """, (total_fine, reg_number))
    
    connection.commit()
    print(f"Updated accommodation fines for {len(students_with_fines)} students in finance_table")
    cursor.close()

def main():
    try:
        # Connect to database
        print("Connecting to database...")
        connection = mysql.connector.connect(**db_config)
        print("Connected successfully!")
        
        # Create hostels and rooms
        print("\n" + "="*50)
        print("CREATING HOSTELS AND ROOMS")
        print("="*50)
        create_hostels_and_rooms(connection)
        
        # Create accommodation items
        print("\n" + "="*50)
        print("CREATING ACCOMMODATION ITEMS")
        print("="*50)
        create_accommodation_items(connection)
        
        # Populate student accommodation (for first year)
        print("\n" + "="*50)
        print("POPULATING STUDENT ACCOMMODATION (FIRST YEAR)")
        print("="*50)
        populate_student_accommodation(connection)
        
        # Update finance table with fines
        print("\n" + "="*50)
        print("UPDATING FINANCE TABLE WITH ACCOMMODATION FINES")
        print("="*50)
        update_finance_table(connection)
        
        # Summary
        print("\n" + "="*50)
        print("FINAL SUMMARY")
        print("="*50)
        
        cursor = connection.cursor()
        
        # Count accommodated students (first year)
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM student_accommodation 
            WHERE is_accommodated = 1 AND year_of_study = 1
        """)
        accommodated_students = cursor.fetchone()[0]
        
        # Count total accommodation records
        cursor.execute("SELECT COUNT(*) FROM student_accommodation")
        total_records = cursor.fetchone()[0]
        
        # Count students with fines
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM accommodation_issued_items 
            WHERE status = 'overdue' AND fine_amount > 0
        """)
        students_with_fines = cursor.fetchone()[0]
        
        # Total fines
        cursor.execute("""
            SELECT SUM(fine_amount) FROM accommodation_issued_items 
            WHERE status = 'overdue'
        """)
        total_fines = cursor.fetchone()[0] or 0
        
        print(f"\nAccommodation Statistics:")
        print(f"  - Total students: 100")
        print(f"  - Students accommodated in First Year: {accommodated_students}")
        print(f"  - Total accommodation records: {total_records}")
        print(f"  - Students with overdue items/fines: {students_with_fines}")
        print(f"  - Total accommodation fines: KES {total_fines:,.2f}")
        
        print("\nSample First Year Accommodation Records:")
        cursor.execute("""
            SELECT sa.reg_number, h.hostel_name, sa.room_number, sa.semester
            FROM student_accommodation sa
            JOIN hostels h ON sa.hostel_id = h.id
            WHERE sa.is_accommodated = 1 AND sa.year_of_study = 1
            LIMIT 20
        """)
        samples = cursor.fetchall()
        for sample in samples:
            print(f"  {sample[0]} | {sample[1]} | Room {sample[2]} | Semester {sample[3]}")
        
        cursor.close()
        
    except mysql.connector.Error as err:
        print(f"Database Error: {err}")
    except Exception as e:
        print(f"Error: {e}")
    finally:
        if 'connection' in locals() and connection.is_connected():
            connection.close()
            print("\nDatabase connection closed.")

if __name__ == "__main__":
    main()