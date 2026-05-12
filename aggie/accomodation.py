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

# Accommodation items - ONLY 3 items as per your requirement
ACCOMMODATION_ITEMS = [
    {'name': 'Room Key', 'value': 500},
    {'name': 'Dustbin', 'value': 300},
    {'name': 'Mattress', 'value': 3000}
]

# Students who will lose their keys (5-7 students only)
STUDENTS_WITH_LOST_KEYS = [
    'G126/002/2022',   # Computer Science student
    'G127/005/2022',   # BIT student
    'EDS/003/2022',    # Education Science student
    'EDA/007/2022',    # Education Arts student
    'G126/015/2022',   # Computer Science student
    'G127/018/2022',   # BIT student
    'EDS/012/2022'     # Education Science student
]

def get_student_gender(reg_number):
    """Determine student gender based on registration number pattern"""
    if reg_number.startswith('G126') or reg_number.startswith('G127'):
        try:
            parts = reg_number.split('/')
            if len(parts) >= 2:
                num = int(parts[1])
                return 'male' if num % 2 == 0 else 'female'
        except:
            pass
        return random.choice(['male', 'female'])
    elif reg_number.startswith('EDS') or reg_number.startswith('EDA'):
        try:
            parts = reg_number.split('/')
            if len(parts) >= 2:
                num = int(parts[1])
                return 'male' if num % 2 == 0 else 'female'
        except:
            pass
        return random.choice(['male', 'female'])
    else:
        return random.choice(['male', 'female'])

def get_accommodation_status():
    """
    First year students only: 75% chance of accommodation
    """
    return random.random() < 0.75

def get_hostel_and_room(gender, semester):
    """Assign hostel and room based on gender and semester"""
    if gender == 'male':
        hostel_name = 'Turkwel' if semester == 1 else 'Elementaita'
    else:
        hostel_name = 'Vickie' if semester == 1 else 'Yatta'
    
    rooms = ROOMS_PER_HOSTEL.get(hostel_name, ['101'])
    room_number = random.choice(rooms)
    
    return hostel_name, room_number

def create_hostels_and_rooms(connection):
    """Create hostels and rooms"""
    cursor = connection.cursor()
    
    # Disable foreign key checks
    cursor.execute("SET FOREIGN_KEY_CHECKS = 0")
    
    # Clear existing data in correct order
    cursor.execute("TRUNCATE TABLE accommodation_issued_items")
    cursor.execute("TRUNCATE TABLE student_accommodation")
    cursor.execute("TRUNCATE TABLE rooms")
    cursor.execute("TRUNCATE TABLE hostels")
    cursor.execute("TRUNCATE TABLE accommodation_items")
    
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
    print(f"Created {len(HOSTELS['male']) + len(HOSTELS['female'])} hostels with rooms")
    cursor.close()

def create_accommodation_items(connection):
    """Create accommodation items (only 3 items)"""
    cursor = connection.cursor()
    
    for item in ACCOMMODATION_ITEMS:
        cursor.execute("""
            INSERT INTO accommodation_items (item_name, item_value)
            VALUES (%s, %s)
        """, (item['name'], item['value']))
    
    connection.commit()
    print(f"Created {len(ACCOMMODATION_ITEMS)} accommodation items: Room Key (KES 500), Dustbin (KES 300), Mattress (KES 3000)")
    cursor.close()

def get_all_students(connection):
    """Fetch all students from database"""
    cursor = connection.cursor(dictionary=True)
    cursor.execute("SELECT reg_number, first_name, last_name, year_of_study FROM students")
    students = cursor.fetchall()
    cursor.close()
    return students

def populate_student_accommodation(connection):
    """Populate student accommodation for FIRST YEAR ONLY"""
    cursor = connection.cursor()
    
    students = get_all_students(connection)
    
    cursor.execute("SELECT hostel_name, id FROM hostels")
    hostels = {row[0]: row[1] for row in cursor.fetchall()}
    
    cursor.execute("SELECT id, room_number, hostel_id FROM rooms")
    rooms_data = cursor.fetchall()
    room_ids = {}
    for room_id, room_number, hostel_id in rooms_data:
        room_ids[(room_number, hostel_id)] = room_id
    
    total_accommodated = 0
    year_of_study = 1  # ONLY FIRST YEAR STUDENTS GET ACCOMMODATION
    
    for student in students:
        reg_number = student['reg_number']
        gender = get_student_gender(reg_number)
        
        for semester in [1, 2]:
            is_accommodated = get_accommodation_status()
            
            if is_accommodated:
                hostel_name, room_number = get_hostel_and_room(gender, semester)
                hostel_id = hostels.get(hostel_name)
                room_id = room_ids.get((room_number, hostel_id))
                
                cursor.execute("""
                    INSERT INTO student_accommodation 
                    (reg_number, year_of_study, semester, hostel_id, room_id, room_number, is_accommodated)
                    VALUES (%s, %s, %s, %s, %s, %s, %s)
                """, (reg_number, year_of_study, semester, hostel_id, room_id, room_number, True))
                total_accommodated += 1
                
                # Issue accommodation items for this student
                issue_accommodation_items(cursor, reg_number, semester)
            else:
                cursor.execute("""
                    INSERT INTO student_accommodation 
                    (reg_number, year_of_study, semester, is_accommodated)
                    VALUES (%s, %s, %s, %s)
                """, (reg_number, year_of_study, semester, False))
    
    connection.commit()
    print(f"Accommodated {total_accommodated} students in FIRST YEAR")
    cursor.close()

def issue_accommodation_items(cursor, reg_number, semester):
    """Issue accommodation items (Key, Dustbin, Mattress) - only for first year"""
    cursor.execute("SELECT id, item_name, item_value FROM accommodation_items")
    items = cursor.fetchall()
    
    for item in items:
        # Issue date based on semester (first year 2022/2023)
        if semester == 1:
            issue_date = datetime(2022, 8, 15) + timedelta(days=random.randint(0, 30))
        else:
            issue_date = datetime(2023, 1, 10) + timedelta(days=random.randint(0, 30))
        
        # Determine if item is returned
        if item[1] == 'Room Key':
            # Only specific students lose keys
            lost_key = reg_number in STUDENTS_WITH_LOST_KEYS
            returned = not lost_key
        else:
            # Dustbin and Mattress - 98% return rate (almost always returned)
            returned = random.random() < 0.98
        
        returned_date = None
        status = 'issued'
        fine_amount = 0
        
        if returned:
            # Return at end of semester
            if semester == 1:
                return_date = datetime(2022, 12, 10) + timedelta(days=random.randint(-5, 5))
            else:
                return_date = datetime(2023, 5, 15) + timedelta(days=random.randint(-5, 5))
            
            returned_date = return_date
            status = 'returned'
        else:
            # Not returned - fine is the item value (lost item)
            fine_amount = item[2]  # Key=500, Dustbin=300, Mattress=3000
            status = 'overdue'
        
        cursor.execute("""
            INSERT INTO accommodation_issued_items 
            (reg_number, item_id, item_name, issued_date, returned_date, status, fine_amount)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """, (reg_number, item[0], item[1], issue_date.date(), 
              returned_date.date() if returned_date else None, status, fine_amount))

def update_finance_table(connection):
    """Update finance_table with hostel fines"""
    cursor = connection.cursor()
    
    # Add hostel_fine column if it doesn't exist
    try:
        cursor.execute("SHOW COLUMNS FROM finance_table LIKE 'hostel_fine'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE finance_table ADD COLUMN hostel_fine DECIMAL(10,2) DEFAULT 0")
    except:
        pass
    
    # Reset all hostel_fines to 0 first
    cursor.execute("UPDATE finance_table SET hostel_fine = 0")
    
    # Get students with unpaid fines (only those who lost keys)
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
        print(f"  {reg_number}: Hostel fine KES {total_fine:,.2f}")
    
    connection.commit()
    print(f"Updated hostel fines for {len(students_with_fines)} students in finance_table")
    cursor.close()

def main():
    try:
        print("Connecting to database...")
        connection = mysql.connector.connect(**db_config)
        print("Connected successfully!")
        
        # Create hostels and rooms
        print("\n" + "="*50)
        print("CREATING HOSTELS AND ROOMS")
        print("="*50)
        create_hostels_and_rooms(connection)
        
        # Create accommodation items (only 3 items)
        print("\n" + "="*50)
        print("CREATING ACCOMMODATION ITEMS")
        print("="*50)
        create_accommodation_items(connection)
        
        # Populate student accommodation (FIRST YEAR ONLY)
        print("\n" + "="*50)
        print("POPULATING STUDENT ACCOMMODATION (FIRST YEAR ONLY)")
        print("="*50)
        populate_student_accommodation(connection)
        
        # Update finance table with fines
        print("\n" + "="*50)
        print("UPDATING FINANCE TABLE WITH HOSTEL FINES")
        print("="*50)
        update_finance_table(connection)
        
        # Summary
        print("\n" + "="*50)
        print("FINAL SUMMARY")
        print("="*50)
        
        cursor = connection.cursor()
        
        # Count accommodated students (first year only)
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM student_accommodation WHERE is_accommodated = 1 AND year_of_study = 1
        """)
        accommodated_students = cursor.fetchone()[0]
        
        # Count students with lost keys
        cursor.execute("""
            SELECT COUNT(DISTINCT reg_number) FROM accommodation_issued_items 
            WHERE item_name = 'Room Key' AND status = 'overdue' AND fine_amount > 0
        """)
        students_with_lost_keys = cursor.fetchone()[0]
        
        # Total fines
        cursor.execute("""
            SELECT SUM(fine_amount) FROM accommodation_issued_items 
            WHERE status = 'overdue'
        """)
        total_fines = cursor.fetchone()[0] or 0
        
        print(f"\nAccommodation Statistics:")
        print(f"  - Total students: 100")
        print(f"  - Students accommodated in FIRST YEAR: {accommodated_students}")
        print(f"  - Students who lost keys: {students_with_lost_keys}")
        print(f"  - Total hostel fines: KES {total_fines:,.2f}")
        
        print("\nStudents who owe hostel fines:")
        cursor.execute("""
            SELECT aii.reg_number, aii.item_name, aii.fine_amount
            FROM accommodation_issued_items aii
            WHERE aii.status = 'overdue' AND aii.fine_amount > 0
            ORDER BY aii.reg_number
        """)
        fines = cursor.fetchall()
        for fine in fines:
            print(f"  {fine[0]}: Lost {fine[1]} - Fine: KES {fine[2]:,.2f}")
        
        print("\nSample First Year Accommodation Records:")
        cursor.execute("""
            SELECT sa.reg_number, h.hostel_name, sa.room_number, sa.semester
            FROM student_accommodation sa
            JOIN hostels h ON sa.hostel_id = h.id
            WHERE sa.is_accommodated = 1 AND sa.year_of_study = 1
            LIMIT 10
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